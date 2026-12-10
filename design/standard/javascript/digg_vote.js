/*!
 * sevenx_digg: the AJAX vote (progressive enhancement of the vote forms).
 *
 * Every vote control is a form (content/datatype/collect/ezdiggboxoption.tpl) that posts to contextual/action and
 * works without JavaScript. When the form carries data-digg-ajax, a click on its "digg it" or "undigg" link is sent
 * to ezjscore (ezjscore/call, digg::vote) with the form's own fields instead: the count and the link change in place
 * and a short notice says what happened (role=status). If the call fails for any reason (no network, a 403, an
 * answer that is not the expected JSON) the form is posted as before. No library needed.
 *
 * Copyright (C) 1998 - 2026 7x and the Exponential Foundation. GNU General Public License v2.0 (or any later version).
 */
(function () {
    'use strict';

    // with JavaScript the vote links show (digg_vote.css); without it the <noscript> buttons post the form
    document.documentElement.className += ' digg-js';

    if (!window.fetch || !window.FormData || !document.addEventListener || !Element.prototype.closest) {
        return; // the plain form post stays
    }

    var LINK = 'form[data-digg-ajax] ul.news-digg li.digg-it a, form[data-digg-ajax] ul.news-digg li.undigg-it a';
    var statusBox = null;
    var statusTimer = null;

    function say(text, kind) {
        if (!text) {
            return;
        }
        if (!statusBox) {
            statusBox = document.createElement('div');
            statusBox.id = 'digg-vote-status';
            statusBox.className = 'digg-vote-status';
            statusBox.setAttribute('role', 'status');
            statusBox.setAttribute('aria-live', 'polite');
            document.body.appendChild(statusBox);
        }
        statusBox.textContent = text;
        statusBox.className = 'digg-vote-status is-visible' + (kind ? ' is-' + kind : '');
        if (statusTimer) {
            clearTimeout(statusTimer);
        }
        statusTimer = setTimeout(function () {
            statusBox.className = 'digg-vote-status';
        }, 3500);
    }

    function optionRadios(form) {
        return form.querySelectorAll('input[type=radio][name^="ContentObjectAttribute_data_option_value_"]');
    }

    function chooseOption(form, option) {
        var radios = optionRadios(form);
        for (var i = 0; i < radios.length; i++) {
            radios[i].checked = String(radios[i].value) === String(option);
        }
    }

    // the way it always worked: post the form, with the clicked button's name as the action
    function postForm(form, option) {
        chooseOption(form, option);
        var action = document.createElement('input');
        action.type = 'hidden';
        action.name = 'ActionCollectDiggInformation';
        action.value = option === 1 ? 'UnDigg it' : 'Digg it';
        form.appendChild(action);
        HTMLFormElement.prototype.submit.call(form);
    }

    function callURL(form) {
        var action = form.getAttribute('action') || '/contextual/action';
        var base = action.replace(/contextual\/action\/?$/, '');
        if (base.charAt(base.length - 1) !== '/') {
            base += '/';
        }
        return base + 'ezjscore/call';
    }

    function fieldValue(form, name) {
        var field = form.querySelector('input[name="' + name + '"]');
        return field ? field.value : '';
    }

    // the count and the link of every vote control of the story on the page
    function show(objectID, state) {
        var forms = document.querySelectorAll('form[data-digg-ajax]');
        for (var i = 0; i < forms.length; i++) {
            var form = forms[i];
            if (fieldValue(form, 'ContentObjectID') !== String(objectID)) {
                continue;
            }
            var list = form.querySelector('ul.news-digg');
            if (!list) {
                continue;
            }
            if (typeof state.count === 'number') {
                var count = list.querySelector('li.digg-count a') || list.querySelector('li.digg-count');
                if (count) {
                    count.textContent = state.count + ' diggs'; // as the template writes it
                }
            }
            if (typeof state.dugg === 'boolean') {
                var item = list.querySelector('li.digg-it, li.undigg-it');
                if (item) {
                    var wantClass = state.dugg ? 'undigg-it' : 'digg-it';
                    if (item.className !== wantClass) {
                        var link = item.querySelector('a') || document.createElement('a');
                        var fresh = document.createElement('li');
                        var freshLink = document.createElement('a');
                        fresh.className = wantClass;
                        fresh.id = state.dugg ? 'undiglink0' : 'diglink0';
                        freshLink.href = state.dugg ? (item.getAttribute('data-undigg-href') || '#') : '#';
                        freshLink.textContent = state.dugg ? 'undigg' : 'digg it';
                        freshLink.className = 'digg-vote-js-only';
                        if (!state.dugg && link.getAttribute('href') && link.getAttribute('href') !== '#') {
                            fresh.setAttribute('data-undigg-href', link.getAttribute('href'));
                        }
                        fresh.appendChild(freshLink);
                        var hadFocus = document.activeElement === link;
                        item.parentNode.replaceChild(fresh, item);
                        if (hadFocus) {
                            freshLink.focus();
                        }
                    }
                }
            }
        }
    }

    function vote(form, option) {
        var list = form.querySelector('ul.news-digg');
        form.setAttribute('data-digg-pending', '1');
        form.setAttribute('aria-busy', 'true');
        if (list) {
            list.classList.add('is-pending');
        }
        chooseOption(form, option);
        var data = new FormData(form);
        data.append('ActionCollectDiggInformation', option === 1 ? 'UnDigg it' : 'Digg it');
        data.append('ezjscServer_function_arguments', 'digg::vote');
        var headers = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
        var token = fieldValue(form, 'ezxform_token');
        if (token) {
            headers['X-CSRF-Token'] = token;
        }
        var done = function () {
            form.removeAttribute('data-digg-pending');
            form.removeAttribute('aria-busy');
            if (list) {
                list.classList.remove('is-pending');
            }
        };
        fetch(callURL(form), { method: 'POST', body: data, headers: headers, credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(function (answer) {
                var result = answer && !answer.error_text ? answer.content : null;
                if (!result || typeof result !== 'object' || typeof result.ok !== 'boolean' || result.status === 'invalid') {
                    throw new Error('unexpected answer');
                }
                done();
                show(fieldValue(form, 'ContentObjectID'), result);
                say(result.message, result.ok ? 'ok' : 'notice');
            })
            .catch(function () {
                done();
                postForm(form, option); // as without JavaScript
            });
    }

    // capture: before the link's own onclick, which would post the form
    document.addEventListener('click', function (event) {
        var link = event.target && event.target.closest ? event.target.closest(LINK) : null;
        if (!link || event.button > 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        var form = link.closest('form');
        event.preventDefault();
        event.stopImmediatePropagation();
        if (form.getAttribute('data-digg-pending')) {
            return;
        }
        vote(form, link.parentNode.classList.contains('undigg-it') ? 1 : 0);
    }, true);
}());
