<?php
/**
 * Plugin Name: Сервис 101 · Справочник по ремонту
 * Author: Gordey_ap01
 * Version: 2.0.0
 * Description: Темы, связанные услуги и переходы к штатным формам темы Service101.
 */
declare(strict_types=1);
namespace S101Guide;
defined('ABSPATH') || exit;

const GROUPS = ['telefony'=>'Телефоны','noutbuki'=>'Ноутбуки','kompyutery'=>'Компьютеры',
    'pristavki'=>'Приставки','gejmpady'=>'Геймпады','videokarty'=>'Видеокарты','workshop'=>'Мастерская'];
const TYPES = ['telefony'=>'Смартфон или планшет','noutbuki'=>'Ноутбук','kompyutery'=>'Компьютер',
    'pristavki'=>'Игровая приставка','gejmpady'=>'Геймпад','videokarty'=>'Видеокарта','workshop'=>'Другое'];
const CITY = 'Комсомольск-на-Амуре';
const ROOT = '/spravochnik/';

require_once __DIR__.'/s101-guide/articles.php';
if(function_exists('is_admin') && is_admin())require_once __DIR__.'/s101-guide/editor.php';

function url(string $slug=''): string {
    return home_url(ROOT.($slug!==''?$slug.'/':''));
}
function photo(string $group): string {
    $file=$group==='workshop'?'onsite-master.webp':($group===''?'service-101-hero.webp':'categories/'.$group.'.png');
    return get_stylesheet_directory_uri().'/assets/'.$file;
}
function target(array $item,string $action): string {
    $row=isset($item['path']) && in_array($action,['service','book'],true);
    $fragment=$row?'s101-'.rawurlencode($item['code']):($action==='visit'?'onsite-service':'contacts');
    return add_query_arg(['s101_guide'=>$item['id'],'s101_action'=>$action],home_url($row?$item['path']:'/')).'#'.$fragment;
}
function section(string $group): array {
    return ['id'=>$group?:'index','g'=>$group,'title'=>$group!==''?GROUPS[$group]:''];
}
function bare(string $name): string {
    $value=$_GET[$name]??'';
    return is_string($value)?sanitize_key(wp_unslash($value)):'';
}
function link_data(): array {
    $key=bare('s101_guide');
    $action=bare('s101_action');
    if($key==='' || !in_array($action,['ask','visit','book','service'],true))return [];
    $item=topics()[$key]??null;
    if(!$item && ($key==='index' || isset(GROUPS[$key])))$item=section($key==='index'?'':$key);
    if(!$item || ($action==='service' && empty($item['path'])))return [];
    $path=wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
    if(wp_parse_url(target($item,$action),PHP_URL_PATH)!==$path)return [];
    return ['action'=>$action,'type'=>TYPES[$item['g']]??'','subject'=>$item['title'],
            'model'=>$item['model']??'','code'=>$item['code']??'','back'=>url($key==='index'?'':$key)];
}
function files(): void {
    if(!function_exists('s101_reference'))return;
    $base=plugin_dir_url(__FILE__).'s101-guide/';
    wp_enqueue_style('s101-guide-nav',$base.'nav.css',[],filemtime(__DIR__.'/s101-guide/nav.css'));
    wp_enqueue_script('s101-guide-nav',$base.'guide.js',['s101-app'],filemtime(__DIR__.'/s101-guide/guide.js'),true);
}
add_action('wp_enqueue_scripts',__NAMESPACE__.'\files',40);
add_action('wp_footer',static function(){
    if(!function_exists('s101_reference'))return;
    echo '<nav class="g101-foot" aria-label="Справочная информация"><a href="'.esc_url(url()).'">Справочник по ремонту</a></nav>';
    $data=link_data();
    if($data)echo '<script type="application/json" id="g101-target">'.wp_json_encode($data,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_HEX_APOS|JSON_UNESCAPED_UNICODE).'</script>';
},5);

function map_xml(array $all): void {
    status_header(200);
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach(array_merge([''],array_keys(GROUPS),array_keys($all)) as $slug)
        echo '<url><loc>'.esc_xml(url($slug)).'</loc></url>';
    echo '</urlset>';
}
add_filter('robots_txt', static function($text,$public) {
    if($public && wp_get_environment_type()==='production' && function_exists('s101_reference'))
        $text.="\nSitemap: ".home_url(ROOT.'sitemap.xml')."\n";
    return $text;
},20,2);

function route(): void {
    if(!function_exists('s101_reference') || !in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true))return;
    $path=wp_parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    $prefix=wp_parse_url(url(),PHP_URL_PATH);
    if(!is_string($path)||!is_string($prefix))return;
    if($path===rtrim($prefix,'/')){wp_safe_redirect(url(),301);exit;}
    if(!str_starts_with($path,$prefix))return;
    $slug=substr($path,strlen($prefix));
    $all=topics();
    header('X-Service101-Guide: '.(ready()?'wordpress':'seed'));
    if($slug==='sitemap.xml'){map_xml($all);exit;}
    if(!preg_match('~^(?:[a-z0-9-]+/?)?$~D',$slug))return;
    $slug=rtrim($slug,'/');
    $article=$slug===''?preview_article():null;
    if($article){
        $slug=$article['id'];
    }else{
        $article=$all[$slug]??null;
    }
    if($slug!==''&&!$article&&!isset(GROUPS[$slug]))return;
    if(!str_ends_with($path,'/')){wp_safe_redirect(url($slug),301);exit;}
    global $wp_query;
    $wp_query->is_404=false;
    $wp_query->is_home=false;
    status_header(200);
    header('Content-Type: text/html; charset=utf-8');
    $group=$article['g']??$slug;
    $items=array_filter($all,static fn($r)=>$group===''||$r['g']===$group);
    $heading=$article['title']??($group===''?'Справочник по ремонту':GROUPS[$group]);
    $title=$heading.($article?'':' · '.($group?'Справочник · ':'').'Комсомольск-на-Амуре').' | Сервис 101';
    $desc=$article['intro']??($group?GROUPS[$group].'. ':'').'Как распознать неисправность, что проверить до ремонта и когда обратиться к мастеру. Услуги и запись в два филиала Сервиса 101 в Комсомольске-на-Амуре.';
    if(!empty($article['seo_title']))$title=$article['seo_title'];
    if(!empty($article['seo_desc']))$desc=$article['seo_desc'];
    $hero=image_url((int)($article['cover']??0))?:photo($group);
    $canonical=url($slug);
    $crumbs=['Главная'=>home_url('/'),'Справочник'=>url()];
    if($group!=='')$crumbs[GROUPS[$group]]=url($group);
    if($article)$crumbs[$heading]=$canonical;
    $trail=[];
    foreach($crumbs as $label=>$href)$trail[]=['@type'=>'ListItem','position'=>count($trail)+1,'name'=>$label,'item'=>$href];
    $org=['@type'=>'Organization','@id'=>home_url('/#service101'),'name'=>'Сервис 101','url'=>home_url('/'),
          'telephone'=>'+79940760101','areaServed'=>['@type'=>'City','name'=>CITY]];
    $node=['@type'=>$article?'Article':'CollectionPage','name'=>$heading,'url'=>$canonical,
         'inLanguage'=>'ru-RU','description'=>$desc,'image'=>$hero,'publisher'=>['@id'=>$org['@id']]];
    if($article){
        $node+=['headline'=>$heading,'mainEntityOfPage'=>$canonical,'articleSection'=>GROUPS[$group],
           'author'=>['@type'=>'Person','name'=>'Gordey_ap01'],'articleBody'=>implode("\n",array_merge([$article['intro']],$article['body']))];
    }else{
        $links=[];
        foreach($items as $r)$links[]=['@type'=>'ListItem','position'=>count($links)+1,'url'=>url($r['id']),'name'=>$r['title']];
        $node['mainEntity']=['@type'=>'ItemList','itemListElement'=>$links];
    }
    $graph=[$org,$node,['@type'=>'BreadcrumbList','itemListElement'=>$trail]];
    if(isset($article['path']))$graph[]=['@type'=>'Service','name'=>$article['service'],
        'url'=>target($article,'service'),'provider'=>['@id'=>$org['@id']],'areaServed'=>$org['areaServed']];
    foreach(['Вокзальная, 47','Орехова, 54'] as $n=>$address)$graph[]=[
       '@type'=>'LocalBusiness','@id'=>url().'#office-'.($n+1),'name'=>'Сервис 101 · '.$address,'telephone'=>$org['telephone'],
       'parentOrganization'=>['@id'=>$org['@id']],'openingHours'=>'Mo-Su 10:00-19:00',
       'address'=>['@type'=>'PostalAddress','addressCountry'=>'RU','addressLocality'=>CITY,'streetAddress'=>'ул. '.$address]];
    add_filter('pre_get_document_title',static fn()=>esc_html($title),99);
    add_action('wp_enqueue_scripts',static function(){
        wp_enqueue_style('s101-guide',plugin_dir_url(__FILE__).'s101-guide/guide.css',['s101-guide-nav'],filemtime(__DIR__.'/s101-guide/guide.css'));
    },50);
    require __DIR__.'/s101-guide/page.php';
    exit;
}
add_action('template_redirect',__NAMESPACE__.'\route',-20);
