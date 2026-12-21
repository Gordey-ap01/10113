/* Справочник · Gordey_ap01 */
(() => {
    'use strict';
    const byId = id => document.getElementById('sg-' + id);
    if (!byId('initial')) return;
    const initial = JSON.parse(byId('initial').textContent);
    const blocks = byId('blocks'), sources = byId('sources');
    const form = document.getElementById('post');
    const el = (tag, cls, text) => {
        const node = document.createElement(tag);
        if (cls) node.className = cls;
        if (text) node.textContent = text;
        return node;
    };
    const button = (label, action, title = label) => {
        const b = el('button', 'button', label);
        b.type = 'button';
        b.title = title;
        b.setAttribute('aria-label', title);
        b.addEventListener('click', action);
        return b;
    };
    function control(parent, obj, key, label, options = null, rows = 0) {
        const wrap = el('label', '', label);
        const input = el(options ? 'select' : rows ? 'textarea' : 'input');
        if (options) Object.entries(options).forEach(([k,v]) => input.add(new Option(v,k)));
        if (rows) input.rows = rows;
        input.value = obj[key] ?? '';
        input.addEventListener('input', () => { obj[key] = input.value; });
        wrap.append(input);
        parent.append(wrap);
        return input;
    }
    function choose(callback) {
        const frame = wp.media({title:'Фотография для справочника', library:{type:'image'},
            multiple:false, button:{text:'Использовать фотографию'}});
        frame.on('select', () => callback(frame.state().get('selection').first().toJSON()));
        frame.open();
    }
    const displayUrl = file => file.sizes?.medium_large?.url || file.sizes?.medium?.url || file.url;
    function cover() {
        if (!Number(byId('cover-id').value)) byId('cover').src = initial.covers[byId('group').value];
        byId('cover').style.objectPosition = form.elements['sg[cover_focus]'].value;
    }
    byId('choose').onclick = () => choose(file => {
        byId('cover-id').value = file.id;
        byId('cover').src = displayUrl(file);
        form.elements['sg[cover_alt]'].value = file.alt || '';
    });
    byId('reset').onclick = () => {
        byId('cover-id').value = 0;
        form.elements['sg[cover_alt]'].value = '';
        form.elements['sg[cover_focus]'].value = 'center';
        cover();
    };
    byId('group').onchange = cover;
    form.elements['sg[cover_focus]'].onchange = cover;
    cover();

    function imageFields(parent, obj) {
        const grid = el('div','sg-picture'), controls = el('div','sg-fields');
        const preview = el('div','sg-picture-view'), frame = el('div','sg-frame');
        const image = el('img');
        image.alt = '';
        frame.append(image);
        preview.append(frame);
        grid.append(preview,controls);
        parent.append(grid);
        obj.width ||= 100;
        obj.align ||= 'center';
        obj.focus ||= 'center';
        control(controls,obj,'title','Заголовок фотографии');
        const caption = control(controls,obj,'text','Подпись',null,2);
        const alt = control(controls,obj,'alt','Описание для экранных дикторов');
        alt.placeholder = 'По умолчанию — заголовок фото и статьи';
        const settings = el('div','sg-settings');
        controls.append(settings);
        const width = control(settings,obj,'width','Ширина',{100:'100 %',75:'75 %',50:'50 %'});
        const align = control(settings,obj,'align','Положение',{left:'Слева',center:'По центру',right:'Справа'});
        const focus = control(settings,obj,'focus','Область фото',initial.focus);
        const picker = button('Выбрать фото',() => choose(file => {
            obj.media = file.id;
            obj.url = displayUrl(file);
            alt.value = obj.alt = file.alt || '';
            if (!obj.text && file.caption) caption.value = obj.text = file.caption;
            paint();
        }));
        const reset = button('Вернуть исходное',() => {
            obj.media = 0;
            obj.url = '';
            alt.value = obj.alt = '';
            paint();
        });
        preview.append(picker, reset);
        function paint() {
            reset.hidden = !obj.scene || !obj.media;
            const crop = !obj.url && obj.sprite;
            focus.parentNode.hidden = !obj.url;
            image.hidden = !crop && !obj.url;
            frame.style.width = Number(obj.width) + '%';
            frame.style.marginInlineStart = obj.align === 'left' ? '0' : 'auto';
            frame.style.marginInlineEnd = obj.align === 'right' ? '0' : 'auto';
            image.removeAttribute('style');
            picker.textContent = image.hidden ? 'Выбрать фото' : 'Заменить фото';
            picker.title = picker.textContent;
            picker.setAttribute('aria-label',picker.textContent);
            if (crop) {
                const [,row,col,url] = obj.sprite;
                image.src = url;
                Object.assign(image.style,{position:'absolute',width:'214%',height:'auto',
                    left:col ? '-110.5%' : '-3.5%',top:['-5.28%','-115.85%','-226.42%'][row]});
            } else if (obj.url) {
                image.src = obj.url;
                image.style.objectPosition = obj.focus;
            }
        }
        [width,align,focus].forEach(field => field.addEventListener('change',paint));
        paint();
    }
    function updateOrder() {
        let step = 0;
        [...blocks.children].forEach((box,i) => {
            box.querySelector('strong').textContent = box.record.type === 'text' ? 'Текст · ' + (++step) : 'Фотография';
            const buttons = box.querySelectorAll('.sg-toolbar button');
            buttons[0].disabled = !i;
            buttons[1].disabled = !box.nextElementSibling;
        });
    }
    function addBlock(obj) {
        const box = el('section','sg-block sg-' + obj.type);
        box.record = obj;
        const tools = el('div','sg-toolbar');
        const move = up => {
            const neighbor = up ? box.previousElementSibling : box.nextElementSibling;
            if (!neighbor) return;
            if (up) blocks.insertBefore(box,neighbor);
            else blocks.insertBefore(neighbor,box);
            updateOrder();
            box.scrollIntoView({block:'nearest'});
        };
        tools.append(el('strong'),button('↑',()=>move(true),'Передвинуть вверх'),
            button('↓',()=>move(false),'Передвинуть вниз'),button('Удалить',()=>{
                if ((obj.title || obj.text || obj.media || obj.scene) && !window.confirm('Удалить этот блок из статьи?')) return;
                box.remove();
                updateOrder();
            }));
        box.append(tools);
        if (obj.type === 'photo') imageFields(box,obj);
        else {
            control(box,obj,'title','Подзаголовок');
            control(box,obj,'text','Текст',null,4);
        }
        blocks.append(box);
        updateOrder();
        return box;
    }
    initial.blocks.forEach(addBlock);
    for (const type of ['text','photo']) byId('add-'+type).onclick = () => {
        const box = addBlock({type});
        box.scrollIntoView({block:'center'});
        box.querySelector(type === 'text' ? 'input' : '.sg-picture button').focus();
    };
    function addSource(pair) {
        const row = el('div','sg-source');
        row.record = pair;
        control(row,pair,0,'Название');
        const link = control(row,pair,1,'Ссылка на сайт');
        link.type = 'url';
        link.placeholder = 'https://';
        row.append(button('Удалить',()=>row.remove(),'Удалить ссылку'));
        sources.append(row);
    }
    initial.sources.forEach(addSource);
    byId('add-source').onclick = () => addSource(['','']);
    byId('find').oninput = e => {
        const query = e.target.value.toLowerCase().trim();
        for (const opt of byId('service').options) {
            opt.hidden = opt.value && opt.value !== 'keep' && !opt.text.toLowerCase().includes(query);
        }
    };
    byId('find').onkeydown = e => { if (e.key === 'Enter') e.preventDefault(); };
    function serialize() {
        byId('layout').value = JSON.stringify({
            blocks:[...blocks.children].map(box => {
                const {sprite,url,...data} = box.record;
                return data;
            }),
            sources:[...sources.children].map(row => row.record)
        });
    }
    const snapshot = () => {
        serialize();
        return JSON.stringify([...new FormData(form)].filter(([name]) => name.startsWith('sg[')));
    };
    const original = snapshot();
    let saving = false;
    form.addEventListener('submit', () => { serialize(); saving = true; },true);
    window.addEventListener('beforeunload',event=>{
        if (!saving && original !== snapshot()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
})();
