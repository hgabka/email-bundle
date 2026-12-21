/**
 * Preview of an email template or layout in the admin (see views/Admin/_mail_preview.html.twig).
 * Posts the values of the edit form (unsaved ones too) to the preview route and shows the answer in a modal.
 */
(function () {
    'use strict';

    // the page of the web version of a message: the mail is already in the frame, only the marks and the width are ours
    var staticFrame = document.querySelector('iframe[data-hg-static]');
    if (staticFrame) {
        staticFrame.srcdoc = highlight(deviceWidthToFrame(staticFrame.getAttribute('srcdoc') || ''));
        bindWidth(document, staticFrame);
    }

    var root = document.getElementById('hg-email-preview');
    var modal = document.getElementById('hg-email-preview-modal');
    if (!root || !modal) {
        return;
    }

    var url = root.getAttribute('data-url');
    var kind = root.getAttribute('data-kind');
    var currentLocale = root.getAttribute('data-locale');
    var frame = document.getElementById('hg-preview-frame');
    var textBox = document.getElementById('hg-preview-text');
    var errorBox = document.getElementById('hg-preview-error');
    var localeBox = document.getElementById('hg-preview-locales');
    var token = 0;

    function editForm() {
        var field = document.querySelector('[name*="[translations]["]');

        return field ? field.form : null;
    }

    // CKEditor keeps the text in its own frame: copy it back to the textarea first
    function syncEditors() {
        if (window.CKEDITOR && window.CKEDITOR.instances) {
            Object.keys(window.CKEDITOR.instances).forEach(function (key) {
                window.CKEDITOR.instances[key].updateElement();
            });
        }
    }

    function collect(locale) {
        var form = editForm();
        var data = {locale: locale, layout: null, translations: {}};
        if (!form) {
            return data;
        }

        syncEditors();
        var pattern = /\[translations\]\[([^\]]+)\]\[(subject|contentText|contentHtml|fromName|fromEmail)\]$/;
        Array.prototype.forEach.call(form.querySelectorAll('input[name], textarea[name]'), function (field) {
            var match = pattern.exec(field.name);
            if (match) {
                (data.translations[match[1]] = data.translations[match[1]] || {})[match[2]] = field.value;
            }
        });

        var layout = form.querySelector('select[name$="[layout]"]');
        if (layout) {
            data.layout = layout.value || null;
        }

        return data;
    }

    // The mail clients on a phone answer the "device width" queries with the width of the phone; a frame in a desktop
    // browser would answer with the width of the monitor, and a narrow frame would never show the mobile layout of
    // the mail. In the frame the device is the frame.
    function deviceWidthToFrame(html) {
        return html.replace(/\(\s*(min|max)-device-(width|height)\b/gi, '($1-$2');
    }

    // «variable» places are shown marked, in the text only (not in tags or attributes)
    function highlight(html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
        var nodes = [];
        while (walker.nextNode()) {
            if (walker.currentNode.nodeValue.indexOf('\u00AB') !== -1) {
                nodes.push(walker.currentNode);
            }
        }

        nodes.forEach(function (node) {
            var parts = node.nodeValue.split(/(\u00AB[^\u00BB]*\u00BB)/);
            var fragment = doc.createDocumentFragment();
            parts.forEach(function (part) {
                if (part.charAt(0) === '\u00AB' && part.charAt(part.length - 1) === '\u00BB') {
                    var mark = doc.createElement('mark');
                    mark.setAttribute('style', 'background:#fff3b0;color:inherit;padding:0 2px;border-radius:2px');
                    mark.textContent = part;
                    fragment.appendChild(mark);
                } else if (part !== '') {
                    fragment.appendChild(doc.createTextNode(part));
                }
            });
            node.parentNode.replaceChild(fragment, node);
        });

        return '<!DOCTYPE html>' + doc.documentElement.outerHTML;
    }

    // the buttons with a data-hg-width set the width of the frame
    function bindWidth(scope, target) {
        var buttons = scope.querySelectorAll('[data-hg-width]');
        Array.prototype.forEach.call(buttons, function (button) {
            button.addEventListener('click', function () {
                Array.prototype.forEach.call(buttons, function (other) {
                    other.classList.toggle('active', other === button);
                });
                target.style.width = button.getAttribute('data-hg-width');
            });
        });
    }

    function showError(message) {
        errorBox.textContent = message;
        errorBox.hidden = false;
    }

    function renderLocales(locales, active, names) {
        localeBox.innerHTML = '';
        (locales || []).forEach(function (locale) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-default' + (locale === active ? ' active' : '');
            button.textContent = (names && names[locale]) || locale.toUpperCase();
            button.addEventListener('click', function () {
                load(locale);
            });
            localeBox.appendChild(button);
        });
    }

    function render(result) {
        errorBox.hidden = true;
        currentLocale = result.locale;
        renderLocales(result.locales, result.locale, result.localeNames);

        if (kind === 'template') {
            document.getElementById('hg-preview-from').textContent = result.from;
            document.getElementById('hg-preview-to').textContent = result.to;
            document.getElementById('hg-preview-subject').textContent = result.subject;
            textBox.textContent = result.text;
        }
        frame.srcdoc = highlight(deviceWidthToFrame(result.html));
    }

    function load(locale) {
        var current = ++token;
        errorBox.hidden = true;
        frame.srcdoc = '<p style="font:14px sans-serif;color:#777">' + root.getAttribute('data-loading') + '</p>';

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            body: JSON.stringify(collect(locale))
        }).then(function (response) {
            return response.json().then(function (body) {
                return {ok: response.ok, body: body};
            });
        }).then(function (answer) {
            if (current !== token) {
                return; // an older answer: a newer request is on its way
            }
            if (!answer.ok) {
                frame.srcdoc = '';
                showError(answer.body && answer.body.error ? answer.body.error : root.getAttribute('data-error'));
                return;
            }
            render(answer.body);
        }).catch(function () {
            if (current === token) {
                frame.srcdoc = '';
                showError(root.getAttribute('data-error'));
            }
        });
    }

    // the width of the mail: desktop or mobile
    bindWidth(modal, frame);

    // html or text part
    Array.prototype.forEach.call(modal.querySelectorAll('[data-hg-tab]'), function (link) {
        link.addEventListener('click', function (event) {
            event.preventDefault();
            var text = link.getAttribute('data-hg-tab') === 'text';
            Array.prototype.forEach.call(modal.querySelectorAll('[data-hg-tab]'), function (other) {
                other.parentNode.classList.toggle('active', other === link);
            });
            document.getElementById('hg-preview-html').hidden = text;
            textBox.hidden = !text;
        });
    });

    // test mail: the mail with the sample data to one address (templates only)
    var testUrl = root.getAttribute('data-test-url');
    var testButton = document.getElementById('hg-preview-test-send');
    if (testUrl && testButton) {
        var testInput = document.getElementById('hg-preview-test-email');
        var testStatus = document.getElementById('hg-preview-test-status');
        var sendLabel = testButton.textContent;

        var showStatus = function (message, success) {
            testStatus.textContent = message;
            testStatus.className = 'help-block ' + (success ? 'text-success' : 'text-danger');
            testStatus.hidden = false;
        };

        testButton.addEventListener('click', function () {
            var data = collect(currentLocale);
            data.email = testInput.value.trim();
            testStatus.hidden = true;
            testButton.disabled = true;
            testButton.textContent = testButton.getAttribute('data-sending');

            fetch(testUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                body: JSON.stringify(data)
            }).then(function (response) {
                return response.json().then(function (body) {
                    return {ok: response.ok, body: body};
                });
            }).then(function (answer) {
                if (answer.ok) {
                    showStatus(answer.body.message, true);
                } else {
                    showStatus(answer.body && answer.body.error ? answer.body.error : root.getAttribute('data-error'), false);
                }
            }).catch(function () {
                showStatus(root.getAttribute('data-error'), false);
            }).then(function () {
                testButton.disabled = false;
                testButton.textContent = sendLabel;
            });
        });
    }

    // the button goes next to the save buttons
    function addButton() {
        var actions = document.querySelector('.sonata-ba-form-actions');
        if (!actions || document.getElementById('hg-email-preview-button')) {
            return;
        }

        var button = document.createElement('button');
        button.type = 'button';
        button.id = 'hg-email-preview-button';
        button.className = 'btn btn-info';
        button.innerHTML = '<i class="fa fa-eye" aria-hidden="true"></i> ';
        button.appendChild(document.createTextNode(root.getAttribute('data-label')));
        button.addEventListener('click', function () {
            if (window.jQuery) {
                window.jQuery(modal).modal('show');
            }
            load(currentLocale);
        });
        actions.insertBefore(button, actions.firstChild);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', addButton);
    } else {
        addButton();
    }
})();
