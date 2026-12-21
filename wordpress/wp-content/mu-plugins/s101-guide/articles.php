<?php
/** Статьи справочника · Gordey_ap01 */
declare(strict_types=1);
namespace S101Guide;
defined('ABSPATH') || exit;

const POST_TYPE = 's101_guide';
const READY = 's101_guide_import_v1';
const KINDS = ['Симптом','Ремонт','Оснащение'];
const SERVICE_FIELDS = ['path','code','service','model'];
const FOCUS = ['center'=>'По центру','top'=>'Сверху','bottom'=>'Снизу','left'=>'Слева','right'=>'Справа'];

add_action('init',static function(){
    register_post_type(POST_TYPE,[
        'labels'=>[
            'name'=>'Справочник','singular_name'=>'Статья справочника','menu_name'=>'Справочник',
            'add_new'=>'Добавить статью','add_new_item'=>'Новая статья справочника',
            'edit_item'=>'Редактировать статью','all_items'=>'Все статьи','search_items'=>'Найти статью',
            'not_found'=>'Статьи не найдены','not_found_in_trash'=>'В корзине нет статей',
        ],
        'public'=>false,'show_ui'=>true,'show_in_menu'=>true,'show_in_rest'=>false,
        'publicly_queryable'=>false,'query_var'=>false,'rewrite'=>false,'exclude_from_search'=>true,
        'menu_icon'=>'dashicons-book-alt','map_meta_cap'=>true,'capability_type'=>'page',
        'supports'=>['title','revisions'],
    ]);
});

// Core starts its revision history on updates. Keep the imported version
// available for undo on the very first edit as well.
add_action('pre_post_update',static function($id){
    if(get_post_type($id)===POST_TYPE && !wp_get_post_revisions($id,['numberposts'=>1,'fields'=>'ids'])){
        wp_save_post_revision($id);
    }
});

function seed(): array {
    static $data;
    return $data ??= json_decode(file_get_contents(__DIR__.'/topics.json'),true,16,JSON_THROW_ON_ERROR);
}

function step_names(string $kind): array {
    return match($kind){
        'Ремонт'=>['Перед ремонтом','Как проходит работа','Что проверить при выдаче'],
        'Оснащение'=>['Что нужно для работы','Как это используют','Как проверяют результат'],
        default=>['Что можно проверить','Что сделает мастер','Что уточнить при выдаче']
    };
}

// Keep the original reading order, including urgent advice before the first photo.
function initial_content(array $item): array {
    $data=array_intersect_key($item,array_flip(['g','kind','sources',...SERVICE_FIELDS]));
    $data['notice']='Иллюстрации для справочника созданы с помощью ИИ. Детали вашей модели могут выглядеть иначе.';
    $steps=step_names($item['kind']);
    $names=match($item['kind']){
        'Оснащение'=>['Оборудование','В работе'],
        'Ремонт'=>['Перед ремонтом','В мастерской'],
        default=>['Как это выглядит','На что обратить внимание']
    };
    $art=$item['illustrations'];
    $start=1+6*($art['sheet']-1)+2*$art['row'];
    $blocks=[];
    foreach($item['body'] as $i=>$text){
        $blocks[]=['type'=>'text','title'=>$steps[$i],'text'=>$text];
        if($i<2)$blocks[]=['type'=>'photo','scene'=>$start+$i,'title'=>$names[$i],'text'=>$art['labels'][$i]];
    }
    if(!in_array($item['id'],['water','swelling'],true))[$blocks[0],$blocks[1]]=[$blocks[1],$blocks[0]];
    $data['blocks']=$blocks;
    return $data;
}

function encode_content(array $data): string {
    return wp_json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_THROW_ON_ERROR);
}

function scene(int $number): array {
    $n=$number-1;
    $sheet=1+intdiv($n,6);
    return [$sheet,intdiv($n%6,2),$n%2,plugin_dir_url(__FILE__).sprintf('pictures/scene-%02d.webp',$sheet)];
}

function image_url(int $id,string $size='large'): string {
    if(!$id || !wp_attachment_is_image($id) || get_post_status($id)==='trash')return '';
    $file=wp_get_attachment_image_url($id,$size);
    return $file?:'';
}

function article_from_post(\WP_Post $post): ?array {
    $data=json_decode($post->post_content,true);
    if(!is_array($data)||!isset(GROUPS[$data['g']??''])||!in_array($data['kind']??'',KINDS,true)
        ||!is_array($data['blocks']??null))return null;
    $data['id']=$post->post_name?:'topic-'.$post->ID;
    $data['title']=$post->post_title;
    $data['intro']=$post->post_excerpt;
    $data['body']=array_column(array_filter($data['blocks'],static fn($b)=>$b['type']==='text'),'text');
    return $data;
}

function ready(): bool {
    return function_exists('get_option') && (bool)get_option(READY);
}

function topics(): array {
    $out=[];
    if(!ready()){
        foreach(seed() as $slug=>$item)$out[$slug]=$item+initial_content($item);
        return $out;
    }
    $posts=get_posts(['post_type'=>POST_TYPE,'post_status'=>'publish','has_password'=>false,
        'numberposts'=>-1,'orderby'=>['menu_order'=>'ASC','ID'=>'ASC'],
        'update_post_term_cache'=>false,'update_post_meta_cache'=>false]);
    foreach($posts as $post){
        $article=article_from_post($post);
        if($article)$out[$article['id']]=$article;
    }
    return $out;
}

// Never overwrite an editor's work, even when resuming an interrupted installation.
function import_articles(): bool {
    if(ready())return true;
    $lock=READY.'_lock';
    $started=(int)get_option($lock,0);
    if($started && time()-$started>600)delete_option($lock);
    if(!add_option($lock,time(),'','no'))return false;
    try{
        if(ready())return true;
        $admins=get_users(['role'=>'administrator','fields'=>'ID','number'=>1,'orderby'=>'ID','order'=>'ASC']);
        $author=(int)($admins[0]??get_current_user_id());
        if(!$author)return false;
        $order=0;
        foreach(seed() as $slug=>$item){
            $order+=10;
            $existing=get_page_by_path($slug,OBJECT,[POST_TYPE]);
            if(!$existing){
                $id=wp_insert_post(wp_slash([
                    'post_type'=>POST_TYPE,'post_status'=>'publish','post_name'=>$slug,
                    'post_title'=>$item['title'],'post_excerpt'=>$item['intro'],'post_author'=>$author,
                    'post_content'=>encode_content(initial_content($item)),'menu_order'=>$order,
                    'comment_status'=>'closed','ping_status'=>'closed',
                ]),true);
                if(is_wp_error($id)||!$id)return false;
                $existing=get_post($id);
            }
            if(!$existing||$existing->post_name!==$slug||$existing->post_status!=='publish'
                ||!article_from_post($existing))return false;
        }
        update_option(READY,count(seed()),true);
        return ready();
    }finally{
        delete_option($lock);
    }
}

add_action('wp_loaded',static function(){
    if(wp_get_environment_type()==='staging' && !ready()
        && wp_parse_url(home_url(),PHP_URL_HOST)==='wp-stage.xn--101-eddot8cge.xn--p1ai'){
        import_articles();
    }
});

function preview_article(): ?array {
    if(empty($_GET['guide_preview'])||!is_user_logged_in())return null;
    $id=absint($_GET['guide_preview']);
    $post=get_post($id);
    if(!$post || $post->post_type!==POST_TYPE || !current_user_can('edit_post',$id)
        || !wp_verify_nonce(bare('_wpnonce'),'s101_preview_'.$id))return null;
    $article=article_from_post($post);
    if($article){
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow, noarchive');
    }
    return $article;
}
