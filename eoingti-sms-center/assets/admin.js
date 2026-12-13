(() => {
    const root = document.querySelector('.esms');
    if (!root) return;
    const mode = root.querySelector('[data-recipient-mode]');
    if (mode) {
        const update = () => root.querySelectorAll('[data-mode]').forEach(panel => {
            panel.hidden = panel.dataset.mode !== mode.value;
            panel.querySelectorAll('input, select, textarea').forEach(field => { field.disabled = panel.hidden; });
        });
        mode.addEventListener('change', update);
        update();

        const body = root.querySelector('[data-message-body]');
        const type = root.querySelector('[data-message-type]');
        const count = root.querySelector('[data-byte-count]');
        const preview = root.querySelector('[data-message-preview]');
        const updateBody = () => {
            const estimate = value => Array.from(value.trim()).reduce((sum, char) => sum + (char.codePointAt(0) < 128 ? 1 : 2), 0);
            const bytes = estimate(body.value);
            const format = type.value === 'auto' ? (bytes > 90 ? 'lms' : 'sms') : type.value;
            const limit = format === 'lms' ? 2000 : 90;
            count.textContent = '예상 ' + bytes + ' / ' + limit + '바이트 · ' + format.toUpperCase() + (bytes > limit ? ' · 제한 초과 예상' : '');
            count.classList.toggle('is-over', bytes > limit);
            const title = root.querySelector('[data-message-title]');
            const titleCount = root.querySelector('[data-title-count]');
            if (title && titleCount) {
                const n = estimate(title.value);
                title.required = format === 'lms';
                titleCount.textContent = '예상 ' + n + ' / 40바이트' + (n > 40 ? ' · 제한 초과 예상' : '') + (format === 'lms' ? ' · 필수' : ' · 장문일 때 사용');
                titleCount.classList.toggle('is-over', n > 40);
            }
            preview.textContent = body.value || '작성한 내용이 표시됩니다.';
        };
        body.addEventListener('input', updateBody);
        const title = root.querySelector('[data-message-title]');
        if (title) title.addEventListener('input', updateBody);
        type.addEventListener('change', updateBody);
        updateBody();
    }
    const composeForm = root.querySelector('#esms-compose');
    const confirmForm = root.querySelector('[data-confirm-preview]');
    const staleNotice = root.querySelector('[data-preview-stale]');
    if (composeForm && confirmForm && staleNotice) {
        let stale = false;
        const invalidatePreview = () => {
            if (stale) return;
            stale = true;
            staleNotice.hidden = false;
            confirmForm.querySelectorAll('input[name=confirm], button').forEach(control => {
                control.disabled = true;
                if (control.type === 'checkbox') control.checked = false;
            });
        };
        composeForm.addEventListener('input', invalidatePreview);
        composeForm.addEventListener('change', invalidatePreview);
        confirmForm.addEventListener('submit', event => {
            if (!stale) return;
            event.preventDefault();
            composeForm.scrollIntoView({block:'start'});
        });
    }
    const all = root.querySelector('[data-select-all]');
    const compose = root.querySelector('[data-compose-selected]');
    if (!all || !compose) return;
    const boxes = Array.from(root.querySelectorAll('[data-contact-id]:not(:disabled)'));
    const selected = () => boxes.filter(box => box.checked);
    const updateSelection = () => {
        const total = selected().length;
        compose.disabled = total === 0;
        all.disabled = !boxes.length;
        all.checked = boxes.length > 0 && total === boxes.length;
        all.indeterminate = total > 0 && total < boxes.length;
        compose.textContent = total ? '선택한 ' + total + '명에게 문자 작성' : '선택한 주소에 문자 작성';
    };
    all.addEventListener('change', () => {
        boxes.forEach(box => { box.checked = all.checked; });
        updateSelection();
    });
    boxes.forEach(box => box.addEventListener('change', updateSelection));
    compose.addEventListener('click', () => {
        const url = new URL(compose.dataset.url, window.location.href);
        url.searchParams.set('select', selected().map(box => box.value).join(','));
        window.location.assign(url);
    });
    updateSelection();
})();
