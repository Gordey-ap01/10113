/* Справочник · Сервис 101 · Gordey_ap01 */
(() => {
  'use strict';
  function navigation() {
    const source = document.querySelector('.g101-foot a');
    if (!source || document.querySelector('.g101-nav')) return;
    const link = source.cloneNode(false);
    link.className = 'g101-nav';
    link.textContent = 'Справочник';
    document.querySelector('.site-header .header-actions')?.prepend(link);
    const mobile = document.querySelector('.mobile-b2b-strip');
    if (mobile) {
      const row = document.createElement('div');
      row.className = 'g101-mobilenav';
      mobile.before(row);
      row.append(link.cloneNode(true), mobile);
    }
  }
  function search() {
    const input = document.getElementById('g101-q');
    if (!input) return;
    const tabs = document.querySelector('.g101-filters');
    const cards = [...document.querySelectorAll('#topics .g101-card')];
    const raw = JSON.parse(document.getElementById('g101-index').textContent);
    const clean = s => s.toLowerCase().replace(/ё/g, 'е').replace(/[^a-zа-я0-9]+/g,' ').trim();
    const synonyms = {айфон:'iphone',андроид:'android',джойстик:'геймпад',смартфон:'телефон',комп:'компьютер',пк:'компьютер',акб:'аккумулятор',дисплей:'экран',залил:'влага',пс5:'playstation'};
    const tokens = s => clean(s).split(/\s+/).filter(Boolean).map(t => synonyms[t] || t);
    const index = cards.map(el => tokens(raw[el.dataset.key]).join(' '));
    let kind = 'Все';
    function update() {
      const q = tokens(input.value.slice(0,100));
      let found = 0;
      cards.forEach((card,i) => {
        card.hidden = (kind !== 'Все' && card.dataset.kind !== kind) ||
          !q.every(word => index[i].includes(word) || (word.length >= 5 && index[i].includes(word.slice(0,-2))));
        if (!card.hidden) found++;
      });
      document.querySelectorAll('.g101-group').forEach(el => {el.hidden = !el.querySelector('a.g101-card:not([hidden])');});
      document.getElementById('g101-count').textContent = found + ' из ' + cards.length;
      document.querySelector('.g101-empty').hidden = !!found;
      tabs.querySelectorAll('button').forEach(el => el.setAttribute('aria-pressed',String(el.dataset.kind === kind)));
    }
    tabs.hidden = false;
    tabs.addEventListener('click', e => {if(e.target.dataset.kind){kind = e.target.dataset.kind; update();}});
    input.value = (new URLSearchParams(location.search).get('q') || '').slice(0,100);
    input.addEventListener('input', update);
    input.form.addEventListener('submit',e => {
      e.preventDefault();
      update();
      document.getElementById('topics').scrollIntoView();
    });
    document.getElementById('g101-clear').onclick = () => {kind='Все'; input.value=''; update(); input.focus();};
    update();
  }
  function reach() {
    const data = document.getElementById('g101-target');
    if (!data) return;
    const {action, type, subject, model, code, back} = JSON.parse(data.textContent);
    const fill = (field, text) => {if (field && !field.value) field.value = text;};
    if (action === 'visit' || action === 'ask' || !code) {
      const visit = action === 'visit';
      const form = document.querySelector(visit ? '#onsite-service .onsite-form' : '#contacts .contact-form');
      if (!form) return;
      const select = form.querySelector(visit ? 'select[name="Устройство"]' : 'select[name="Тип устройства"]');
      const target = type && visit && !['Ноутбук','Компьютер'].includes(type) ? 'Другое' : type;
      if (select && !select.value) {
        const option = [...select.options].find(x => x.textContent.trim() === target);
        if (option) select.value = option.value;
      }
      const prefix = action === 'book' ? 'Хочу записаться. ' : visit ? 'Нужен выезд. ' : 'Вопрос мастеру. ';
      if (subject || action === 'book') {
        fill(form.querySelector(visit ? '[name="Неисправность"]' : '[name="Описание"]'), (prefix + subject).trim());
      }
      // Keep the section fragment as a fallback without JS. Native fragment scrolling
      // can run again after DOMContentLoaded and land above the actual form.
      const place = () => {
        const top = form.getBoundingClientRect().top + window.scrollY;
        const header = document.querySelector('.site-header')?.offsetHeight || 88;
        window.scrollTo({top:Math.max(0, top - header - 24),behavior:'instant'});
      };
      place();
      if (document.readyState !== 'complete') {
        const initial = location.href;
        const cancel = new AbortController();
        const options = {signal:cancel.signal, once:true, passive:true};
        ['pointerdown','wheel','keydown','touchstart'].forEach(event =>
          window.addEventListener(event,() => cancel.abort(),options));
        window.addEventListener('load', () => requestAnimationFrame(() => {
          if (!cancel.signal.aborted && initial === location.href) place();
          cancel.abort();
        }), options);
      }
      return;
    }
    const row = [...document.querySelectorAll('.price-row[data-service-id]')].find(el => el.dataset.serviceId.split('|').pop() === code);
    const point = row || document.querySelector('.prices-panel');
    if (!point) return;
    const panel = document.createElement('div');
    panel.className = 'g101-return';
    const a = document.createElement('a');
    a.href = back;
    a.textContent = '← Вернуться к статье';
    panel.append(a, document.createTextNode(row ? 'Сверьте модель устройства перед записью.' : 'Список услуг обновился. Выберите работу для своей модели.'));
    document.querySelector('.prices-panel')?.before(panel);
    if(row) {
      const extra = row.closest('.extra-services[hidden]');
      if(extra) extra.parentElement.querySelector('.expand-services')?.click();
      row.classList.add('g101-selected');
      row.id = 's101-' + code;
      if (action === 'book') {
        if (!row.classList.contains('selected')) row.querySelector('.select-service')?.click();
        document.querySelector('.booking-bar.visible button')?.click();
        fill(document.querySelector('.booking-form [name="Описание неисправности"]'), subject);
        const note = document.querySelector('.modal__dialog:has(.booking-form) .modal__head p');
        if (note && model && type !== 'Ноутбук') {
          note.textContent = 'Услуга для «' + model + '». Если у вас другая модель, закройте окно и выберите её в каталоге.';
        }
      }
    }
    const focusPrice = () => point.scrollIntoView({block:'center',behavior:'instant'});
    if (action !== 'service') {focusPrice(); return;}

    // Prevent the theme's first-frame device tab alignment from starting
    // a competing smooth page scroll. Restore the normal behavior immediately.
    const root = document.documentElement;
    const previous = root.style.scrollBehavior;
    root.style.scrollBehavior = 'auto';
    const initial = location.href;
    const cancel = new AbortController();
    const options = {signal:cancel.signal, once:true, passive:true};
    ['pointerdown','wheel','keydown','touchstart'].forEach(event =>
      window.addEventListener(event,() => cancel.abort(),options));
    const settle = () => {
      if (cancel.signal.aborted || initial !== location.href) return;
      focusPrice();
    };
    requestAnimationFrame(() => {
      root.style.scrollBehavior = previous;
      settle();
    });
    const afterLoad = () => requestAnimationFrame(() => {
      settle();
      cancel.abort();
    });
    if (document.readyState === 'complete') afterLoad();
    else window.addEventListener('load',afterLoad,options);
  }
  function start() {navigation();search();reach();}
  if(document.readyState==='complete')start();
  else window.addEventListener('DOMContentLoaded',start,{once:true});
})();
