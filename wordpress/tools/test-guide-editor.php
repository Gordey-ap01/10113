<?php
/** Справочник · Gordey_ap01. Run via wp eval-file as a local lab administrator only. */
use function S101Guide\{article_from_post,encode_content,initial_content,seed,topics,import_articles};
use const S101Guide\POST_TYPE;

if (PHP_SAPI!=='cli' || !defined('ABSPATH') || wp_get_environment_type()!=='local'
    || !current_user_can('manage_options') || !S101Guide\ready()) {
    throw new RuntimeException('Run on an initialized local WordPress lab only.');
}
require_once WPMU_PLUGIN_DIR.'/s101-guide/editor.php';

$check=static function($ok,string $label): void {
    if(!$ok)throw new RuntimeException($label);
    echo 'PASS '.$label.PHP_EOL;
};
$before=topics();
$slug='guide-check-'.wp_generate_password(12,false);
$slug=strtolower($slug);
$raw=initial_content(seed()['water']);
$original=$_POST;
$id=wp_insert_post(wp_slash([
    'post_type'=>POST_TYPE,'post_status'=>'draft','post_name'=>$slug,
    'post_title'=>'Черновик','post_content'=>encode_content($raw)
]),true);
if(is_wp_error($id)||!$id)throw new RuntimeException('Could not create fixture');
try{
    $check(!isset(topics()[$slug]),'Draft excluded');
    $blocks=$raw['blocks'];
    [$blocks[0],$blocks[1]]=[$blocks[1],$blocks[0]];
    $blocks[0]['align']='right';
    $blocks[0]['width']=75;
    $blocks[1]['text']="Первый абзац\n\nВторой абзац";
    $form=[
        'kind'=>'Ремонт','g'=>'noutbuki','service'=>'keep','order'=>23,
        'slug'=>'index','intro'=>'Тест & проверка',
        'layout'=>wp_json_encode(['blocks'=>$blocks,'sources'=>[['Материал','https://example.org/']]]),
    ];
    $_POST=wp_slash(['sg_nonce'=>wp_create_nonce('sg_save_'.$id),'sg'=>$form]);
    $saved=wp_update_post(['ID'=>$id,'post_status'=>'publish','post_title'=>'Новый заголовок'],true);
    $_POST=$original;
    $check($saved===$id,'Editorial save');
    $published=topics()[$slug]??[];
    $check(($published['title']??'')==='Новый заголовок' && $published['intro']===$form['intro'],'Stable URL and title');
    $check($published['blocks'][0]['type']==='photo' && $published['blocks'][0]['width']===75
        && $published['blocks'][0]['align']==='right' && $published['body'][0]===$blocks[1]['text'],'Photo and paragraph order');
    $check($published['code']===$raw['code'] && $published['g']==='noutbuki','Service and group');
    $check(import_articles() && topics()[$slug]===$published,'Repeat import preserves edits');
    $history=wp_get_post_revisions($id,['order'=>'ASC','orderby'=>'ID']);
    $check(count($history)>=2,'Initial revision retained');
    $check(wp_restore_post_revision(reset($history)->ID)===$id,'Core revision restore');
    $restored=article_from_post(get_post($id));
    $check($restored['blocks']===$raw['blocks'] && $restored['g']===$raw['g'] && $restored['title']==='Черновик','Original reading order and title restored');
    wp_update_post(['ID'=>$id,'post_status'=>'draft']);
    $check(!isset(topics()[$slug]),'Unpublished article disappears');
}finally{
    $_POST=$original;
    wp_delete_post($id,true);
}
$check(topics()===$before,'No changes to existing articles');
