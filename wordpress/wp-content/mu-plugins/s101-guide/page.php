<?php
/** Справочник Сервис 101 · Gordey_ap01 */
namespace S101Guide;
defined('ABSPATH') || exit;
$context=$article??section($group);
$contacts=target($context,'ask');
$date='Ежедневно с 10:00 до 19:00';
$hero=photo($group);
$steps=match($article['kind']??''){
    'Ремонт'=>['Перед ремонтом','Как проходит работа','Что проверить при выдаче'],
    'Оснащение'=>['Что нужно для работы','Как это используют','Как проверяют результат'],
    default=>['Что можно проверить','Что сделает мастер','Что уточнить при выдаче']
};
function illustration(array $item, int $side): void {
    $data=$item['illustrations']??null;
    if(!$data)return;
    $sheet=(int)$data['sheet'];
    $row=(int)$data['row'];
    $file=sprintf('pictures/scene-%02d.webp',$sheet);
    if(!is_file(__DIR__.'/'.$file))return;
    $label=$data['labels'][$side];
    $headings=match($item['kind']){
        'Оснащение'=>['Оборудование','В работе'],
        'Ремонт'=>['Перед ремонтом','В мастерской'],
        default=>['Как это выглядит','На что обратить внимание']
    };
    $url=plugin_dir_url(__FILE__).$file;
    ?>
    <figure class="g101-photo">
      <div class="g101-frame g101-s<?=$sheet?> g101-r<?=$row?> g101-c<?=$side?>">
       <img width="1254" height="1254" src="<?=esc_url($url)?>" decoding="async" loading="<?=$side?'lazy':'eager'?>" alt="<?=esc_attr($headings[$side].' · '.$item['title'])?>">
      </div>
      <figcaption><strong><?=esc_html($headings[$side])?></strong><?=esc_html($label)?></figcaption>
    </figure>
    <?php
}
function card(array $item): void { ?>
 <a class="g101-card" data-key="<?=esc_attr($item['id'])?>" href="<?=esc_url(url($item['id']))?>" data-kind="<?=esc_attr($item['kind'])?>">
    <span><?=esc_html($item['title'])?></span>
    <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
 </a>
<?php } ?>
<!doctype html>
<html lang="ru"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php
// The theme always prints the catalogue description. Replace only this page's metadata.
ob_start();wp_head();$head=ob_get_clean();
echo preg_replace('~<(?:meta\s+name=["\']description["\']|link\s+rel=["\']canonical["\'])[^>]*>~i','',$head);
?>
<meta name="description" content="<?=esc_attr($desc)?>">
<link rel="canonical" href="<?=esc_url($canonical)?>">
<meta property="og:url" content="<?=esc_url($canonical)?>">
<meta property="og:locale" content="ru_RU">
<meta property="og:type" content="<?=$article?'article':'website'?>">
<meta property="og:title" content="<?=esc_attr($title)?>">
<meta property="og:description" content="<?=esc_attr($desc)?>">
<meta property="og:image" content="<?=esc_url($hero)?>">
<script type="application/ld+json"><?=wp_json_encode(['@context'=>'https://schema.org','@graph'=>$graph],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP)?></script>
</head>
<body class="inner-page g101"><?php wp_body_open();s101_reference('header'); ?>
<main id="app">
<div class="container">
<nav class="g101-crumbs" aria-label="Хлебные крошки">
<?php foreach($crumbs as $label=>$href):if($href!==$canonical):?><a href="<?=esc_url($href)?>"><?=esc_html($label)?></a><span aria-hidden="true">/</span>
<?php else:?><span aria-current="page"><?=esc_html($article?'Статья':$label)?></span><?php endif;endforeach;?>
</nav>
<?php if(!$article):?>
<section class="g101-hero <?=$group?'is-small':''?>">
 <div class="g101-copy">
 <p class="g101-over"><?=esc_html(CITY)?> &nbsp; / &nbsp; Сервис 101</p>
 <h1><?=esc_html($heading)?></h1>
 <p><?= $group?'Выберите вопрос или опишите, что произошло с техникой.':'Найдите неисправность по признакам. В каждой статье есть подсказки для проверки и связь с мастером.'?></p>
 <form role="search" class="g101-search" action="<?=esc_url(url($group))?>" method="get">
 <svg viewBox="0 0 24 24" width="24" height="24" stroke="currentColor" stroke-width="2" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
 <input id="g101-q" type="search" name="q" maxlength="100" aria-label="Поиск по справочнику" placeholder="Например, не заряжается">
 <button class="btn btn-primary" type="submit">Найти</button></form>
 <div class="g101-quick"><?php foreach(($group?array_slice(array_keys($items),0,2):['water','laptop-black','drift']) as $key):?>
 <a href="<?=esc_url(url($key))?>"><?=esc_html($group?$all[$key]['title']:['water'=>'Телефон намок','laptop-black'=>'Чёрный экран','drift'=>'Дрифт стика'][$key])?></a>
 <?php endforeach;?></div>
 </div>
 <img src="<?=esc_url($hero)?>" alt="<?=esc_attr($group?GROUPS[$group]:'Мастер Сервиса 101 за ремонтом телефона')?>" fetchpriority="high">
</section>
<nav class="g101-devices" aria-label="Разделы справочника">
<?php foreach(GROUPS as $key=>$name):?>
<a href="<?=esc_url(url($key))?>"<?=$group===$key?' aria-current="page"':''?>><img src="<?=esc_url(photo($key))?>" width="58" height="58" alt=""><span><?=esc_html($name)?></span></a>
<?php endforeach;?>
</nav>
<section id="topics">
<div class="g101-top"><h2>Вопросы и ответы</h2><output aria-live="polite" id="g101-count"><?=count($items)?> из <?=count($items)?></output></div>
<div class="g101-filters" hidden>
<?php foreach(['Все','Симптом','Ремонт','Оснащение'] as $filter):if($filter==='Все'||in_array($filter,array_column($items,'kind'),true)):?>
<button type="button" data-kind="<?=esc_attr($filter)?>" aria-pressed="<?=$filter==='Все'?'true':'false'?>"><?=esc_html(['Симптом'=>'Неисправности','Ремонт'=>'Как ремонтируем'][$filter]??$filter)?></button>
<?php endif;endforeach;?>
</div>
<p class="g101-empty" hidden>По этому запросу ничего не нашлось. <button type="button" id="g101-clear">Сбросить поиск</button> или <a href="<?=esc_url($contacts)?>">спросить у мастера</a>.</p>
<?php foreach(GROUPS as $key=>$name):if($group && $key!==$group)continue;?>
<section class="g101-group">
 <h3><a href="<?=esc_url(url($key))?>"><?=esc_html($name)?></a></h3>
 <div class="g101-grid"><?php foreach($items as $r)if($r['g']===$key)card($r);?></div>
</section>
<?php endforeach;?>
<script type="application/json" id="g101-index"><?=wp_json_encode(
    array_map(static fn($r)=>GROUPS[$r['g']].' '.$r['title'].' '.$r['intro'].' '.implode(' ',$r['body']).' '.($r['service']??''),$items),
    JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE)?></script>
</section>
<?php else:?>
<div class="g101-reading">
<article>
<p class="g101-over"><?=esc_html($article['kind'].' / '.GROUPS[$group])?></p>
<h1><?=esc_html($heading)?></h1><p class="g101-lede"><?=esc_html($desc)?></p>
<nav class="g101-fast" aria-label="Быстрые действия"><?php if(isset($article['path'])):?><a href="<?=esc_url(target($article,'service'))?>">Открыть услугу →</a><?php endif;?><a href="<?=esc_url(target($article,'ask'))?>">Спросить у мастера</a><a href="#g101-help">Запись и выезд ↓</a></nav>
<?php $urgent=in_array($slug,['water','swelling'],true);
if(!$urgent)illustration($article,0);
foreach($article['body'] as $i=>$text):?>
<section class="g101-step"><span aria-hidden="true"><?=sprintf('%02d',$i+1)?></span><div><h2><?=esc_html($steps[$i])?></h2><p><?=esc_html($text)?></p></div></section>
<?php if($i===0&&$urgent)illustration($article,0);
if($i===1)illustration($article,1);
endforeach;?>
<p class="g101-generated">Иллюстрации для справочника созданы с помощью ИИ. Детали вашей модели могут выглядеть иначе.</p>
<?php if($article['sources']):?><div class="g101-cite">Материалы производителя
<?php foreach($article['sources'] as [$label,$href]):?><a href="<?=esc_url($href)?>" rel="noopener noreferrer"><?=esc_html($label)?> ↗</a><?php endforeach;?></div><?php endif;?>
</article>
<aside id="g101-help" aria-label="Помощь мастера">
 <img src="<?=esc_url($hero)?>" alt="<?=esc_attr(GROUPS[$group])?>">
 <div>
 <?php if(isset($article['path'])):?>
 <p class="g101-over">Услуга в каталоге</p>
 <h2><?=esc_html($article['service'])?></h2>
 <p><?= $article['g']==='noutbuki'?'Общие услуги для ноутбуков.':'Пример для «'.esc_html($article['model']).'». Выберите свою модель для уточнения цены.'?></p>
 <a class="btn btn-primary" href="<?=esc_url(target($article,'service'))?>">Открыть услугу →</a>
 <?php else:?><h2>Вопрос по диагностике?</h2><a class="btn btn-primary" href="<?=esc_url(home_url('/#specialization'))?>">Выбрать технику →</a><?php endif;?>
 <a href="<?=esc_url(target($article,'book'))?>">Записаться</a>
 <a href="<?=esc_url(target($article,'ask'))?>">Спросить у мастера</a>
 <a href="<?=esc_url(target($article,'visit'))?>">Заказать выезд</a>
 </div>
</aside>
</div>
<section class="g101-related"><h2>По этой теме</h2><div class="g101-grid">
<?php foreach(array_slice(array_diff_key($items,[$slug=>1]),0,4) as $r)card($r);?>
</div></section>
<?php endif;?>
<section class="g101-local">
<div><p class="g101-over"><?=esc_html(CITY)?></p><h2>Два филиала «Сервиса 101»</h2>
<p id="office-1">ул. Вокзальная, 47</p><p id="office-2">ул. Орехова, 54</p>
<p><?=esc_html($date)?> · <a href="tel:+79940760101">+7 (994) 076-01-01</a></p></div>
<div><a class="btn btn-primary" href="<?=esc_url($contacts)?>">Спросить у мастера</a>
<a href="<?=esc_url(target($context,'book'))?>">Записаться</a>
<a href="<?=esc_url(target($context,'visit'))?>">Заказать выезд мастера →</a></div>
</section>
</div>
<?php s101_state(['page'=>'guide']);?>
</main>
<?php s101_reference('footer');?>
<p class="g101-by">Справочник · <b translate="no">Gordey_ap01</b> · <a href="mailto:gordey.ap01@yandex.ru">gordey.ap01@yandex.ru</a> · <a href="tel:+79098622998">+7 909 862-29-98</a></p>
<?php wp_footer();?></body></html>
