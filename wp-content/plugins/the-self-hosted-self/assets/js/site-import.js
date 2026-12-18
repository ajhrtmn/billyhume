"use strict";
/**
 * Debug Tools -> Match a Local export: uploads the Local export zip in pieces (shared hosting
 * refuses one 200 MB request), then reloads to show the pick list. Also the "tick everything
 * new or changed" button and the confirm before applying.
 */
(function (window, document) {
    'use strict';
    var config = window.bhSiteImport;
    if (!config)
        return;
    var cfg = config;
    function word(text, values) {
        return text.replace(/\{(\w+)\}/g, function (all, key) {
            return Object.prototype.hasOwnProperty.call(values, key) ? String(values[key]) : all;
        });
    }
    function call(path, body, query, contentType) {
        var headers = { 'X-WP-Nonce': cfg.nonce };
        if (contentType)
            headers['Content-Type'] = contentType;
        return fetch(cfg.rest + path + (query ? '?' + query : ''), {
            method: 'POST', credentials: 'same-origin', headers: headers, body: body
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) {
                if (!res.ok)
                    throw new Error(typeof json.message === 'string' ? json.message : 'HTTP ' + res.status);
                return json;
            });
        });
    }
    /** One piece, retried twice: a dropped connection on a long upload shouldn't lose it all. */
    function sendPiece(token, offset, piece, tries) {
        var query = 'token=' + encodeURIComponent(token) + '&offset=' + offset;
        return call('chunk', piece, query, 'application/octet-stream').then(function (json) {
            return Number(json.received);
        }, function (err) {
            if (tries <= 0)
                throw err;
            return new Promise(function (done) { window.setTimeout(done, 2000); }).then(function () {
                return sendPiece(token, offset, piece, tries - 1);
            });
        });
    }
    function setupUpload(box) {
        var input = box.querySelector('[data-bh-site-import-file]');
        var button = box.querySelector('[data-bh-site-import-start]');
        var status = box.querySelector('[data-bh-site-import-status]');
        var bar = box.querySelector('[data-bh-site-import-progress]');
        if (!input || !button || !status || !bar)
            return;
        var fileInput = input, startButton = button, statusLine = status, progress = bar;
        function say(text) { statusLine.textContent = text; }
        startButton.addEventListener('click', function () {
            var file = fileInput.files && fileInput.files[0];
            if (!file) {
                say(cfg.words.choose);
                return;
            }
            var zip = file;
            startButton.disabled = true;
            fileInput.disabled = true;
            progress.hidden = false;
            progress.value = 0;
            say(word(cfg.words.uploading, { percent: '0' }));
            call('start', JSON.stringify({ name: zip.name, size: zip.size }), '', 'application/json').then(function (json) {
                var token = String(json.token);
                var size = Number(json.chunk) || 4194304;
                var offset = 0;
                function next() {
                    if (offset >= zip.size)
                        return Promise.resolve();
                    return sendPiece(token, offset, zip.slice(offset, offset + size), 2).then(function (received) {
                        offset = received;
                        var percent = Math.floor((offset / zip.size) * 100);
                        progress.value = percent;
                        say(word(cfg.words.uploading, { percent: String(percent) }));
                        return next();
                    });
                }
                return next().then(function () {
                    say(cfg.words.reading);
                    return call('finish', null, 'token=' + encodeURIComponent(token), '');
                });
            }).then(function () {
                window.location.reload();
            }, function (err) {
                say(word(cfg.words.failed, { error: err.message }));
                startButton.disabled = false;
                fileInput.disabled = false;
            });
        });
    }
    function setupForm(form) {
        var tick = document.querySelector('[data-bh-site-import-tick]');
        if (tick) {
            tick.addEventListener('click', function () {
                form.querySelectorAll('input[type="checkbox"][data-status]').forEach(function (box) {
                    box.checked = box.getAttribute('data-status') !== 'same';
                });
            });
        }
        form.addEventListener('submit', function (event) {
            var question = form.getAttribute('data-confirm') || '';
            if (question && !window.confirm(question))
                event.preventDefault();
        });
    }
    document.addEventListener('DOMContentLoaded', function () {
        var box = document.querySelector('[data-bh-site-import-upload]');
        if (box)
            setupUpload(box);
        var form = document.querySelector('[data-bh-site-import-form]');
        if (form)
            setupForm(form);
    });
})(window, document);
