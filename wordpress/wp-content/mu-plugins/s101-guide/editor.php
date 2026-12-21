<?php
/** Редактор статей · Gordey_ap01 */
declare(strict_types=1);
namespace S101Guide;
use Service101\Catalog;
defined('ABSPATH') || exit;

add_action('admin_notices',static function(){
    if(get_current_screen()->post_type!==POST_TYPE || ready())return;
    echo '<div class="notice notice-warning"><p>Справочник пока показывает исходные статьи.';
    if(current_user_can('manage_options')){
        echo '</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('s101_import_guide');
        echo '<input type="hidden" name="action" value="s101_import_guide">';
        submit_button('Перенести статьи в WordPress');
        echo '</form><p>';
    }
    echo '</p></div>';
});
add_action('admin_post_s101_import_guide',static function(){
    if(!current_user_can('manage_options'))wp_die('Недостаточно прав.','',['response'=>403]);
    check_admin_referer('s101_import_guide');
    if(!import_articles())wp_die('Перенос не завершён. Исходные статьи по-прежнему доступны. Повторите перенос.');
    wp_safe_redirect(admin_url('edit.php?post_type='.POST_TYPE));
    exit;
});

function view_link(\WP_Post $post): string {
    if($post->post_status==='publish')return url($post->post_name);
    return add_query_arg(['guide_preview'=>$post->ID,'_wpnonce'=>wp_create_nonce('s101_preview_'.$post->ID)],url());
}

add_filter('post_row_actions',static function($actions,$post){
    if($post->post_type!==POST_TYPE)return $actions;
    unset($actions['inline hide-if-no-js']);
    if($post->post_status!=='trash' && current_user_can('edit_post',$post->ID)){
        $actions['guide_view']='<a target="_blank" rel="noopener" href="'.esc_url(view_link($post)).'">Посмотреть</a>';
    }
    return $actions;
},10,2);
add_filter('manage_'.POST_TYPE.'_posts_columns',static function($cols){
    return array_slice($cols,0,2,true)+['guide_group'=>'Раздел','guide_kind'=>'Тип','guide_order'=>'Порядок']+$cols;
});
add_action('manage_'.POST_TYPE.'_posts_custom_column',static function($col,$id){
    $post=get_post($id);
    $article=article_from_post($post);
    if(!$article)return;
    echo esc_html(match($col){
        'guide_group'=>GROUPS[$article['g']],'guide_kind'=>$article['kind'],'guide_order'=>(string)$post->menu_order,default=>'',
    });
},10,2);
add_filter('enter_title_here',static fn($s,$post)=>$post->post_type===POST_TYPE?'Заголовок статьи':$s,10,2);
add_filter('post_updated_messages',static function($m){
    $m[POST_TYPE]=[1=>'Статья обновлена.',4=>'Статья сохранена.',5=>'Восстановлена версия статьи.',
        6=>'Статья опубликована.',7=>'Статья сохранена.',8=>'Статья отправлена на проверку.',
        9=>'Публикация запланирована.',10=>'Черновик сохранён.'];
    return $m;
});

add_action('admin_enqueue_scripts',static function(){
    $screen=get_current_screen();
    if($screen->post_type!==POST_TYPE || $screen->base!=='post')return;
    wp_enqueue_media();
    foreach(['css','js'] as $ext){
        $url=plugin_dir_url(__FILE__).'editor.'.$ext;
        $version=filemtime(__DIR__.'/editor.'.$ext);
        if($ext==='css')wp_enqueue_style('s101-guide-editor',$url,[],$version);
        else wp_enqueue_script('s101-guide-editor',$url,['media-editor'],$version,true);
    }
});

function catalog_rows(): array {
    static $rows;
    if(isset($rows))return $rows;
    $rows=[];
    if(!class_exists(Catalog::class)||!function_exists('s101_device_name'))return $rows;
    $preview=wp_get_environment_type()==='staging' && get_option('s101_public_catalog_preview');
    $devices=Catalog::devices((bool)$preview);
    foreach(Catalog::prices(null,false) as $key=>$price){
        [$device,$code]=explode('|',$key,2);
        if(!isset($devices[$device]))continue;
        $d=$devices[$device];
        $rows[$key]=['path'=>$d['path'],'code'=>$code,'model'=>s101_device_name($d),'service'=>$price['name']];
    }
    return $rows;
}

add_action('add_meta_boxes_'.POST_TYPE,static function($post){
    remove_meta_box('slugdiv',POST_TYPE,'normal');
    add_meta_box('s101-content','Содержание статьи',__NAMESPACE__.'\content_box',POST_TYPE,'normal','high');
    add_meta_box('s101-settings','Карточка в справочнике',__NAMESPACE__.'\settings_box',POST_TYPE,'side','high');
    add_meta_box('s101-links','Услуга, ссылки и поиск',__NAMESPACE__.'\links_box',POST_TYPE,'normal','default');
});

function options(array $values,string $current): void {
    foreach($values as $v=>$label)echo '<option value="'.esc_attr((string)$v).'" '.selected($v,$current,false).'>'.esc_html($label).'</option>';
}

function settings_box(\WP_Post $post): void {
    $data=article_from_post($post);
    $cover=(int)($data['cover']??0);
    $g=$data['g']??'telefony';
    ?>
    <div class="sg-fields">
    <?php if($data):?>
    <a class="button" rel="noopener" target="_blank" href="<?=esc_url(view_link($post))?>"><?=$post->post_status==='publish'?'Открыть статью':'Посмотреть сохранённый черновик'?> ↗</a>
    <?php endif;?>
    <label>Раздел<select name="sg[g]" id="sg-group"><?php options(GROUPS,$g);?></select></label>
    <label>Тип статьи<select name="sg[kind]"><?php options(array_combine(KINDS,KINDS),$data['kind']??KINDS[0]);?></select></label>
    <label>Порядок в разделе<input type="number" step="1" name="sg[order]" value="<?=$data?(int)$post->menu_order:1000?>"></label>
    <label>Адрес после /spravochnik/<input name="sg[slug]" maxlength="150" value="<?=esc_attr($post->post_name)?>" <?=$post->post_name!==''?'readonly':''?> placeholder="Автоматически"></label>
    <strong>Фото у кнопок записи</strong>
    <img id="sg-cover" src="<?=esc_url(image_url($cover,'medium')?:photo($g))?>" alt="">
    <input type="hidden" name="sg[cover]" id="sg-cover-id" value="<?=$cover?>">
    <div><button type="button" class="button" id="sg-choose">Выбрать фото</button>
    <button type="button" class="button-link" id="sg-reset">Из раздела</button></div>
    <label>Описание фото<input name="sg[cover_alt]" value="<?=esc_attr($data['cover_alt']??'')?>" placeholder="По названию раздела"></label>
    <label>Что оставить в кадре<select name="sg[cover_focus]"><?php options(FOCUS,$data['cover_focus']??'center');?></select></label>
    </div>
    <?php
}

function content_box(\WP_Post $post): void {
    wp_nonce_field('sg_save_'.$post->ID,'sg_nonce');
    $data=article_from_post($post);
    $blocks=$data['blocks']??array_map(static fn($name)=>['type'=>'text','title'=>$name,'text'=>''],step_names(KINDS[0]));
    foreach($blocks as &$block){
        if(!empty($block['scene']))$block['sprite']=scene((int)$block['scene']);
        if(!empty($block['media']))$block['url']=image_url((int)$block['media'],'medium_large');
    }
    unset($block);
    $initial=['blocks'=>$blocks,'covers'=>array_map(__NAMESPACE__.'\photo',array_combine(array_keys(GROUPS),array_keys(GROUPS))),
        'sources'=>$data['sources']??[],'focus'=>FOCUS];
    ?>
    <div class="sg-fields">
      <label>Введение<textarea name="sg[intro]" rows="3"><?=esc_textarea($post->post_excerpt)?></textarea></label>
      <p class="description">Блоки идут в порядке чтения. Стрелки перемещают блок вместе с подписью. Пустая строка начинает новый абзац.</p>
      <script type="application/json" id="sg-initial"><?=encode_content($initial)?></script>
      <input type="hidden" name="sg[layout]" id="sg-layout">
      <div id="sg-blocks"></div>
      <div class="sg-toolbar"><button type="button" class="button" id="sg-add-text">+ Текст</button>
        <button type="button" class="button" id="sg-add-photo">+ Фотография</button></div>
      <label>Примечание под статьёй<textarea rows="2" name="sg[notice]"><?=esc_textarea($data['notice']??'')?></textarea></label>
    </div>
    <p class="description">Справочник · <b translate="no">Gordey_ap01</b> · <a href="mailto:gordey.ap01@yandex.ru">gordey.ap01@yandex.ru</a> · <a href="tel:+79098622998">+7 909 862-29-98</a></p>
    <?php
}

function links_box(\WP_Post $post): void {
    $data=article_from_post($post);
    ?>
    <div class="sg-fields">
      <label>Переход по кнопке «Открыть услугу»
      <select name="sg[service]" id="sg-service">
      <?php if(isset($data['path'])):?><option value="keep">Сохранить · <?=esc_html($data['model'].' · '.$data['service'])?></option><?php endif;?>
      <option value="">Без конкретной услуги</option>
      <?php foreach(catalog_rows() as $key=>$row):?>
        <option value="<?=esc_attr($key)?>"><?=esc_html($row['model'].' · '.$row['service'])?></option>
      <?php endforeach;?>
      </select></label>
      <input type="search" id="sg-find" aria-label="Поиск по услугам" placeholder="Найти по модели или услуге">
      <strong>Материалы производителя</strong>
      <div id="sg-sources"></div>
      <div><button type="button" class="button" id="sg-add-source">+ Ссылка</button></div>
      <label>Заголовок для поиска<input name="sg[seo_title]" value="<?=esc_attr($data['seo_title']??'')?>" placeholder="Заголовок статьи и название сервиса"></label>
      <label>Описание для поиска<textarea rows="2" name="sg[seo_desc]" placeholder="По умолчанию используется введение"><?=esc_textarea($data['seo_desc']??'')?></textarea></label>
    </div>
    <?php
}

function field(array $values,string $key,bool $multi=false): string {
    $s=$values[$key]??'';
    if(!is_string($s))return '';
    return $multi?sanitize_textarea_field($s):sanitize_text_field($s);
}

function media_id($id): int {
    $n=absint($id);
    if(!$n)return 0;
    $attachment=get_post($n);
    if(!$attachment||$attachment->post_type!=='attachment'||!wp_attachment_is_image($n)
        ||!current_user_can('read_post',$n)||!in_array($attachment->post_status,['inherit','publish'],true))
        wp_die('Эта фотография недоступна. Выберите другую из медиатеки.');
    return $n;
}

function clean_layout(array $form,?array $old): array {
    $layout=json_decode((string)($form['layout']??''),true);
    if(!is_array($layout['blocks']??null)||!is_array($layout['sources']??null)
        ||!isset(GROUPS[$form['g']??''])||!in_array($form['kind']??'',KINDS,true)){
        wp_die('Не удалось получить все поля статьи. Вернитесь к редактированию и обновите страницу.');
    }
    $data=['g'=>$form['g'],'kind'=>$form['kind'],'blocks'=>[],'sources'=>[],
        'cover'=>media_id($form['cover']??0),'cover_alt'=>field($form,'cover_alt'),
        'cover_focus'=>isset(FOCUS[$form['cover_focus']??''])?$form['cover_focus']:'center',
        'seo_title'=>field($form,'seo_title'),'seo_desc'=>field($form,'seo_desc',true),'notice'=>field($form,'notice',true)];
    foreach($layout['blocks'] as $b){
        if(!is_array($b))continue;
        $block=['title'=>field($b,'title'),'text'=>field($b,'text',true)];
        if(($b['type']??'')==='text'){
            if($block['text']!=='')$data['blocks'][]=['type'=>'text']+$block;
        }elseif(($b['type']??'')==='photo'){
            $scene=absint($b['scene']??0);
            if($scene>102)$scene=0;
            $media=media_id($b['media']??0);
            if(!$media&&!$scene)continue;
            $block+=['type'=>'photo','media'=>$media,'scene'=>$scene,'alt'=>field($b,'alt'),
                'width'=>in_array((int)($b['width']??0),[50,75,100],true)?(int)$b['width']:100,
                'align'=>in_array($b['align']??'',['left','right','center'],true)?$b['align']:'center',
                'focus'=>isset(FOCUS[$b['focus']??''])?$b['focus']:'center'];
            $data['blocks'][]=$block;
        }
    }
    foreach($layout['sources'] as $source){
        if(!is_array($source))continue;
        $name=field($source,'0');
        $url=esc_url_raw((string)($source[1]??''),['http','https']);
        if($name===''&&$url==='')continue;
        if(!$name||!wp_parse_url($url,PHP_URL_HOST))wp_die('Для каждой ссылки нужны название и полный адрес сайта.');
        $data['sources'][]=[$name,$url];
    }
    if(!isset($form['service']))wp_die('Не удалось получить выбранную услугу. Повторите сохранение.');
    $selection=field($form,'service');
    if($selection==='keep'&&isset($old['path'])){
        $data+=array_intersect_key($old,array_flip(SERVICE_FIELDS));
    }elseif($selection!==''){
        $choice=catalog_rows()[$selection]??null;
        if(!$choice)wp_die('Услуга недоступна. Обновите список и выберите другую.');
        $data+=$choice;
    }
    return $data;
}

// Store one validated document in post_content. Core revisions restore the title,
// excerpt, pictures, captions, links and their order together.
add_filter('wp_insert_post_data',static function($data,$postarr){
    if($data['post_type']!==POST_TYPE || wp_doing_ajax() || (!isset($_POST['sg_nonce'])&&!isset($_POST['sg'])))return $data;
    $id=(int)($postarr['ID']??0);
    $post=get_post($id);
    if(!$post || $post->post_type!==POST_TYPE || !current_user_can('edit_post',$id)
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sg_nonce']??'')),'sg_save_'.$id)){
        wp_die('Не удалось подтвердить право на изменение статьи.','',['response'=>403]);
    }
    $form=wp_unslash($_POST['sg']??[]);
    $content=clean_layout($form,article_from_post($post));
    $title=sanitize_text_field(wp_unslash($data['post_title']));
    if(in_array($data['post_status'],['publish','future'],true)
        && (!$title||!in_array('text',array_column($content['blocks'],'type'),true))){
        wp_die('Добавьте заголовок и хотя бы один текстовый блок перед публикацией.');
    }
    $slug=$post->post_name;
    if($slug===''){
        $slug=field($form,'slug');
        if($slug==='')$slug=class_exists(Catalog::class)?Catalog::slug($title):sanitize_title($title);
        $slug=trim(substr(preg_replace('/[^a-z0-9-]+/','-',strtolower($slug)),0,150),'-');
        if(!preg_match('/[a-z]/',$slug)||isset(GROUPS[$slug])||$slug==='index')$slug='topic-'.$id;
    }
    $data['post_name']=wp_unique_post_slug($slug,$id,'publish',POST_TYPE,0);
    $data['post_title']=wp_slash($title);
    $data['post_excerpt']=wp_slash(field($form,'intro',true));
    $data['post_content']=wp_slash(encode_content($content));
    $data['menu_order']=(int)($form['order']??1000);
    $data['comment_status']=$data['ping_status']='closed';
    return $data;
},20,2);

// Make the core revision comparison readable without changing the saved document.
add_filter('_wp_post_revision_field_post_content',static function($raw,$field,$revision){
    if(get_post_type($revision->post_parent?:$revision->ID)!==POST_TYPE)return $raw;
    $data=json_decode($raw,true);
    if(!isset($data['blocks']))return $raw;
    $lines=[GROUPS[$data['g']].' · '.$data['kind']];
    foreach($data['blocks'] as $b){
        if($b['type']==='photo'){
            $source=empty($b['media'])?'Иллюстрация №'.$b['scene']:'Медиатека №'.$b['media'];
            $lines[]=$source.' · '.($b['width']??100).'% · '.FOCUS[$b['align']??'center'].' · кадр '.FOCUS[$b['focus']??'center'];
            $lines[]=$b['alt']??'';
        }
        $lines[]=$b['title'];
        $lines[]=$b['text'];
    }
    foreach($data['sources'] as [$name,$url])$lines[]=$name.' · '.$url;
    $lines[]='Фото у кнопок записи · '.($data['cover']??0).' · '.FOCUS[$data['cover_focus']??'center'];
    foreach(['cover_alt','notice','model','service','path','code','seo_title','seo_desc'] as $key)$lines[]=$data[$key]??'';
    return implode("\n",array_filter($lines));
},10,3);
