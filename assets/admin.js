(function () {
    'use strict';

    document.querySelectorAll('[data-echfam-confirm]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            if (!window.confirm(button.dataset.echfamConfirm)) {
                event.preventDefault();
            }
        });
    });

    const start = document.getElementById('echfam-scan');
    if (!start) {
        return;
    }

    start.addEventListener('click', async function () {
        const status = document.getElementById('echfam-status');
        start.disabled = true;
        let last = 0, count = 0, skipped = 0;
        try {
            while (true) {
                const body = new URLSearchParams({action: 'echfam_scan', _ajax_nonce: echfamData.nonce, last: last});
                const response = await fetch(window.ajaxurl, {method: 'POST', body: body});
                const json = await response.json();
                if (!json.success) {
                    throw new Error(json.data);
                }
                last = json.data.last;
                count += json.data.done;
                skipped += json.data.skipped || 0;
                status.textContent = echfamData.checked.replace('%d', count);
                if (json.data.finished) {
                    break;
                }
            }
            const url = new URL(window.location.href);
            ['msg', 'n', 'c', 'paged'].forEach(function (key) {
                url.searchParams.delete(key);
            });
            if (skipped) {
                url.searchParams.set('msg', 'skipped');
                url.searchParams.set('n', skipped);
            }
            window.location.href = url.toString();
        } catch (e) {
            status.textContent = echfamData.error + ' ' + e.message;
            start.disabled = false;
        }
    });
})();
