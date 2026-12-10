(function () {
    var form = document.getElementById('aue-form');
    if (!form) return;
    var t = window.aueAdmin.i18n;

    // Hide the type and filter choices while "the users ticked on the Users screen" is chosen.
    var filters = form.querySelector('.aue-filters');
    function syncScope() {
        if (!filters) return;
        var scope = form.querySelector('input[name="scope"]:checked');
        filters.hidden = !!scope && scope.value === 'selected';
    }
    form.querySelectorAll('input[name="scope"]').forEach(function (r) { r.addEventListener('change', syncScope); });
    syncScope();

    // "All" / "None" links per field group.
    form.querySelectorAll('[data-aue-toggle]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            var on = link.getAttribute('data-aue-toggle') === 'all';
            link.closest('fieldset').querySelectorAll('input[type="checkbox"]').forEach(function (box) { box.checked = on; });
        });
    });

    // Preview: how many users match, and the first few.
    var countEl = document.getElementById('aue-preview-count');
    var tableEl = document.getElementById('aue-preview-table');
    function cell(tag, text) { var el = document.createElement(tag); el.textContent = text; return el; }
    document.getElementById('aue-preview').addEventListener('click', function () {
        var data = new FormData(form);
        data.set('action', window.aueAdmin.action);
        data.set('nonce', window.aueAdmin.nonce);
        data.delete('_wpnonce');
        countEl.textContent = t.loading;
        tableEl.textContent = '';
        fetch(window.aueAdmin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) throw new Error();
                var d = res.data;
                countEl.textContent = t.matches.replace('%d', d.count) + (d.count > d.rows.length ? ' ' + t.showing.replace('%d', d.rows.length) : '');
                if (!d.rows.length) return;
                var table = document.createElement('table');
                table.className = 'widefat striped';
                var body = document.createElement('tbody');
                d.rows.forEach(function (row) {
                    var tr = document.createElement('tr');
                    row.cells.forEach(function (text, i) {
                        var td = document.createElement('td');
                        if (i === 0) {
                            var a = cell('a', text || '—');
                            a.href = row.link;
                            td.appendChild(a);
                        } else {
                            td.textContent = text;
                        }
                        tr.appendChild(td);
                    });
                    body.appendChild(tr);
                });
                table.appendChild(body);
                tableEl.appendChild(table);
            })
            .catch(function () { countEl.textContent = t.failed; });
    });

    form.addEventListener('submit', function (e) {
        if (!form.querySelector('input[name="fields[]"]:checked')) {
            e.preventDefault();
            window.alert(t.noFields);
        }
    });
})();
