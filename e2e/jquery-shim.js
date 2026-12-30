// Minimal jQuery-compatible shim for the fixture harness. Only the APIs used by
// the shipped lunas.blade.php script are implemented; AJAX uses real XHR.
(function () {
    'use strict';

    function wrap(nodes) {
        var list = Array.prototype.slice.call(nodes || []);
        var wrapper = {
            length: list.length,
            attr: function (name, value) {
                if (arguments.length === 1) {
                    return list[0] ? list[0].getAttribute(name) : undefined;
                }
                list.forEach(function (el) {
                    if (value === false || value === null || value === undefined) {
                        el.removeAttribute(name);
                    } else {
                        el.setAttribute(name, value === true ? name : String(value));
                    }
                });
                return wrapper;
            },
            removeAttr: function (name) {
                list.forEach(function (el) { el.removeAttribute(name); });
                return wrapper;
            },
            each: function (callback) {
                list.forEach(function (el, i) { callback.call(el, i, el); });
                return wrapper;
            },
            map: function (callback) {
                return wrap(list.map(function (el, i) { return callback.call(el, i, el); }));
            },
            val: function (value) {
                if (arguments.length === 0) {
                    return list[0] ? list[0].value : undefined;
                }
                list.forEach(function (el) { el.value = value === null || value === undefined ? '' : String(value); });
                return wrapper;
            },
            html: function (value) {
                if (arguments.length === 0) {
                    return list[0] ? list[0].innerHTML : undefined;
                }
                list.forEach(function (el) { el.innerHTML = value === null || value === undefined ? '' : String(value); });
                return wrapper;
            },
            text: function (value) {
                if (arguments.length === 0) {
                    return list[0] ? list[0].textContent : undefined;
                }
                list.forEach(function (el) { el.textContent = value === null || value === undefined ? '' : String(value); });
                return wrapper;
            },
            data: function (name) {
                if (!list[0]) return undefined;
                var attr = 'data-' + String(name).replace(/[A-Z]/g, function (m) {
                    return '-' + m.toLowerCase();
                });
                var raw = list[0].getAttribute(attr);
                if (raw === null) return undefined;
                if (raw === 'true') return true;
                if (raw === 'false') return false;
                return raw;
            },
            maskMoney: function () {
                return wrapper;
            },
            serialize: function () {
                var el = list[0];
                if (!el) return '';
                var pairs = [];
                Array.prototype.forEach.call(el.querySelectorAll('input, select, textarea'), function (field) {
                    if (!field.name || field.disabled) return;
                    if ((field.type === 'checkbox' || field.type === 'radio') && !field.checked) return;
                    pairs.push(encodeURIComponent(field.name) + '=' + encodeURIComponent(field.value));
                });
                return pairs.join('&');
            }
        };
        list.forEach(function (el, i) { wrapper[i] = el; });
        return wrapper;
    }

    function $(selector) {
        if (selector === document || selector === window) {
            return {
                on: function (event, delegate, handler) {
                    var fn = typeof delegate === 'function' ? delegate : handler;
                    var sel = typeof delegate === 'string' ? delegate : null;
                    String(event).split(/\s+/).filter(Boolean).forEach(function (eventName) {
                        document.addEventListener(eventName, function (e) {
                            if (!sel) return fn.call(document, e);
                            var target = e.target && e.target.closest ? e.target.closest(sel) : null;
                            if (target) return fn.call(target, e);
                        });
                    });
                    return this;
                }
            };
        }
        if (selector instanceof Element) return wrap([selector]);
        if (typeof selector === 'string') {
            var idMatch = selector.match(/^#([\w-]+)$/);
            if (idMatch) {
                var byId = document.getElementById(idMatch[1]);
                return wrap(byId ? [byId] : []);
            }
        }
        return wrap(document.querySelectorAll(selector));
    }

    $.ajax = function (options) {
        var xhr = new XMLHttpRequest();
        var method = (options.type || options.method || 'GET').toUpperCase();
        xhr.open(method, options.url, true);
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        if (options.data !== undefined) {
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
        }
        xhr.onload = function () {
            var data = xhr.responseText;
            var parsedOk = true;
            if (options.dataType === 'json' && xhr.status >= 200 && xhr.status < 300) {
                try {
                    data = JSON.parse(xhr.responseText);
                    xhr.responseJSON = data;
                } catch (err) {
                    parsedOk = false;
                    xhr.responseJSON = undefined;
                }
            } else if (xhr.responseText) {
                try { xhr.responseJSON = JSON.parse(xhr.responseText); } catch (err) { xhr.responseJSON = undefined; }
            }
            if (xhr.status >= 200 && xhr.status < 300 && parsedOk) {
                if (typeof options.success === 'function') options.success(data, 'success', xhr);
            } else if (typeof options.error === 'function') {
                options.error(xhr, parsedOk ? 'error' : 'parsererror', parsedOk ? xhr.statusText : 'parsererror');
            }
            if (typeof options.complete === 'function') options.complete(xhr, parsedOk ? 'success' : 'parsererror');
        };
        xhr.onerror = function () {
            if (typeof options.error === 'function') options.error(xhr, 'error', 'network');
            if (typeof options.complete === 'function') options.complete(xhr, 'error');
        };
        xhr.send(options.data !== undefined ? options.data : null);
        return xhr;
    };

    $.each = function (obj, callback) {
        if (!obj) return obj;
        if (Array.isArray(obj) || (typeof obj.length === 'number' && typeof obj !== 'string')) {
            Array.prototype.forEach.call(obj, function (item, index) { callback.call(item, index, item); });
        } else {
            Object.keys(obj).forEach(function (key) { callback.call(obj[key], key, obj[key]); });
        }
        return obj;
    };

    window.$ = window.jQuery = $;
})();
