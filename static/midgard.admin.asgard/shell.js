$(window).on('load', function() {
    var editor = window.editors[window.midgard_admin_asgard_shell_identifier],
        storage_available = (typeof window.localStorage !== 'undefined' && window.localStorage);

    if (storage_available) {
        $('#save-script').on('click', function(event) {
            event.preventDefault();
            if ($(this).hasClass('disabled')) {
                return;
            }
            var script = editor.getValue();
            window.localStorage.setItem('saved-script', script);
            $('#restore-script').removeClass('disabled');
            update_buttons();
        });
        $('#restore-script').on('click', function(event) {
            event.preventDefault();
            var script = window.localStorage.getItem('saved-script');
            if (script) {
                editor.setValue(script);
            }
        });
        $('#clear-script').on('click', function(event) {
            event.preventDefault();
            if ($(this).hasClass('disabled')) {
                return;
            }
            window.localStorage.removeItem('saved-script');
            $('#restore-script').addClass('disabled');
            editor.setValue('');
            update_buttons();
        });
        if (!window.localStorage.getItem('saved-script')) {
            $('#restore-script').addClass('disabled');
        }
    } else {
        $('#save-script, #restore-script, #clear-script').hide();
    }
    var form_id = window.midgard_admin_asgard_shell_identifier.slice(0, -5),
        form = $("#" + form_id),
        output_wrapper = $('#output-wrapper'),
        detached = null,
        detached_html = null,
        detached_url = null,
        detached_doc = null,
        detached_poll = null,
        run_button = form.find('.form_toolbar [type="submit"]'),
        running = false,
        running_doc = null;

    function update_buttons() {
        var editor_empty = editor.getValue().trim() === '';
        run_button
            .prop('disabled', editor_empty || running)
            .toggleClass('running', running);
        if (storage_available) {
            $('#save-script').toggleClass('disabled', editor_empty);
            $('#clear-script').toggleClass('disabled', editor_empty && !window.localStorage.getItem('saved-script'));
        }
    }
    editor.on('change', update_buttons);
    update_buttons();

    function hint_classes(cm) {
        var cursor = cm.getCursor(),
            line = cm.getLine(cursor.line),
            start = cursor.ch;
        while (start > 0 && /\w/.test(line.charAt(start - 1))) {
            start--;
        }
        var word = line.slice(start, cursor.ch).toLowerCase(),
            before = line.slice(0, start),
            prefix_matches = [],
            other_matches = [];

        // no completion for variables, properties, methods or class constants
        if (word.length < 3 || /(\$|->|::|\?->)$/.test(before)) {
            return null;
        }
        window.midgard_admin_asgard_shell_classes.forEach(function(name) {
            var pos = name.toLowerCase().indexOf(word);
            if (pos === 0) {
                prefix_matches.push(name);
            } else if (pos > 0) {
                other_matches.push(name);
            }
        });
        var list = prefix_matches.concat(other_matches);
        if (list.length === 0 || (list.length === 1 && list[0].toLowerCase() === word)) {
            return null;
        }
        return {
            list: list,
            from: CodeMirror.Pos(cursor.line, start),
            to: cursor
        };
    }

    editor.on('inputRead', function(cm, change) {
        if (cm.state.completionActive || !/\w$/.test(change.text.join(''))) {
            return;
        }
        var token = cm.getTokenAt(cm.getCursor());
        if (   cm.getModeAt(cm.getCursor()).helperType !== 'php'
            || /string|comment/.test(token.type || '')) {
            return;
        }
        cm.showHint({hint: hint_classes, completeSingle: false});
    });

    editor.setOption('gutters', ['CodeMirror-lint-markers']);
    editor.setOption('lint', {
        async: true,
        getAnnotations: function(text, update_linting, options, cm) {
            $.post(window.midgard_admin_asgard_shell_lint_url, {code: text}, function(errors) {
                update_linting(errors.map(function(error) {
                    var line = Math.min(error.line, cm.lineCount()) - 1;
                    return {
                        from: CodeMirror.Pos(line, 0),
                        to: CodeMirror.Pos(line, cm.getLine(line).length),
                        message: error.message,
                        severity: 'error'
                    };
                }));
            });
        }
    });

    function set_maximized(state) {
        output_wrapper.toggleClass('maximized', state);
        $('#maximize-output i')
            .toggleClass('fa-expand', !state)
            .toggleClass('fa-compress', state);
    }

    $('#maximize-output').on('click', function() {
        set_maximized(!output_wrapper.hasClass('maximized'));
    });

    $(document).on('keydown', function(event) {
        if (event.key === 'Escape' && output_wrapper.hasClass('maximized')) {
            set_maximized(false);
        }
    });

    $('#detach-output').on('click', function() {
        var iframe_doc = document.getElementById('shell-runner').contentDocument;
        detached_html = (iframe_doc && iframe_doc.documentElement) ? iframe_doc.documentElement.outerHTML : '';
        if (detached_url) {
            URL.revokeObjectURL(detached_url);
        }
        // blob: URLs are same-origin, so we can still read the popup's content
        detached_url = URL.createObjectURL(new Blob(['<!DOCTYPE html>' + detached_html], {type: 'text/html'}));
        detached = window.open(detached_url, 'shell-runner-window', 'width=900,height=700');
        if (!detached) {
            URL.revokeObjectURL(detached_url);
            detached_url = null;
            return;
        }
        // Keep a copy of the popup's content, and reattach it when the popup gets closed
        detached_doc = null;
        window.clearInterval(detached_poll);
        detached_poll = window.setInterval(function() {
            if (detached.closed) {
                reattach(detached_html);
                return;
            }
            try {
                var doc = detached.document;
                if (running && doc !== running_doc && doc.URL !== 'about:blank' && doc.readyState === 'complete') {
                    set_running(false);
                }
                // Only re-read while output is still streaming in, or when a new page has been loaded
                if (doc.URL !== 'about:blank' && (doc !== detached_doc || doc.readyState !== 'complete')) {
                    detached_html = doc.documentElement.outerHTML;
                    detached_doc = doc;
                }
            } catch (e) {}
        }, 500);
        form.attr('target', 'shell-runner-window');
        set_maximized(false);
        output_wrapper.hide();
        detached.focus();
    });

    function set_running(state) {
        running = state;
        update_buttons();
    }

    $('#shell-runner').on('load', function() {
        set_running(false);
    });

    function reattach(html) {
        if (html) {
            document.getElementById('shell-runner').srcdoc = '<!DOCTYPE html>' + html;
        }
        if (detached_url) {
            URL.revokeObjectURL(detached_url);
            detached_url = null;
        }
        window.clearInterval(detached_poll);
        if (detached) {
            // the popup got closed, so we can't tell when its run finishes
            set_running(false);
        }
        detached = null;
        detached_html = null;
        detached_doc = null;
        form.attr('target', 'shell-runner');
        output_wrapper.show();
    }

    form
        .attr('target', 'shell-runner')
        .attr('action', form.attr('action') + '?ajax')
        .on('submit', function() {
            // Disable only after the submission has been set up, since disabled buttons are not sent with the form
            window.setTimeout(function() {
                set_running(true);
            }, 0);
            if (detached && !detached.closed) {
                try {
                    running_doc = detached.document;
                } catch (e) {
                    running_doc = null;
                }
                detached.focus();
                return;
            }
            // The new run's output replaces the iframe content anyway
            reattach(null);
        });
});
