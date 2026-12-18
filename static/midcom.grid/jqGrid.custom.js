const midcom_jqgrid_presets = {
    autowidth: true,
    altRows: true,
    altclass: 'even',
    deselectAfterSort: false,
    forceFit: true,
    gridview: true,
    headertitles: true,
    height: 'auto',
    hoverrows: true,
    shrinkToFit: true,
    sortable: true,
    autoencode: false,
    datatype: 'xml',
    iconSet: 'fontAwesome',
    jsonReader: {
        repeatitems: false,
        id: '0'
    }
};
$.extend(true, $.jgrid.cmTemplate, {
    title_from_index: {
        title: false,
        cellattr: function (rowId, cellValue, rawObject, cm, rdata) {
            if (cellValue) {
                return ' title="' + rdata['index_' + cm.name] + '"';
            }
        }
    },
    /*
     * Date column (raw data in Y-m-d) with a datepicker in the filter toolbar.
     * Filtering is done on the parsed date values, so the operator can be any of
     * eq, ne, lt, le, gt, ge. Override it in the column with e.g. searchoptions: {sopt: ["ge"]}
     * (specifying more than one operator is not supported)
     */
    date: {
        formatter: 'date',
        classes: 'tabular-nums',
        sorttype: 'date',
        align: 'right',
        fixed: true,
        width: 80,
        searchoptions: {
            sopt: ['eq'],
            dataInit: function(element) {
                if (typeof $.fn.datepicker !== 'function') {
                    return;
                }
                // in the filter toolbar, this is the grid's table element
                const grid = this && this.p ? $(this) : $(element).closest('.ui-jqgrid').find('table.ui-jqgrid-btable').first(),
                    // jqGrid's display format uses PHP date() syntax, datepicker has its own
                    format_map = {d: 'dd', j: 'd', m: 'mm', n: 'm', Y: 'yy', y: 'y', D: 'D', l: 'DD', M: 'M', F: 'MM'},
                    newformat = grid.jqGrid('getGridRes', 'formatter.date.newformat') || 'Y-m-d';

                $(element).datepicker({
                    dateFormat: newformat.replace(/[djmnYyDlMF]/g, char => format_map[char]),
                    changeYear: true,
                    onSelect: function() {
                        if (grid.length && typeof grid[0].triggerToolbar === 'function') {
                            grid[0].triggerToolbar();
                        }
                    }
                });
            }
        }
    },
    /*
     * Date and time column (raw data as unix timestamp), shown in the locale's
     * date format followed by its long time format (with seconds)
     */
    datetime: {
        formatter: function(value, options, rowdata, action) {
            const locale = $(this).jqGrid('getGridRes', 'formatter.date') || {},
                newformat = (locale.newformat || 'Y-m-d') + ' ' + ((locale.masks && locale.masks.LongTime) || 'H:i:s');
            options = $.extend(true, {}, options, {
                date: locale,
                colModel: {formatoptions: {srcformat: 'U', newformat: newformat}}
            });
            return $.fn.fmatter.date.call(this, value, options, rowdata, action);
        },
        sorttype: 'integer',
        classes: 'tabular-nums',
        align: 'center',
        fixed: true,
        width: 150
    }
});

$.jgrid.defaults = $.extend($.jgrid.defaults, midcom_jqgrid_presets);
$.jgrid.search.searchOnEnter = false;
$.jgrid.search.defaultSearch = 'cn';
$.jgrid.search.loadFilterDefaults = false;

const midcom_grid_resize = {
    containment: '#content-text',
    // run synchronously: the callback fires after layout, so size
    // and scroll position can be adjusted before paint
    observer: new ResizeObserver(() => midcom_grid_resize.run()),
    observed: new WeakSet(),
    pending: false,
    init: function() {
        midcom_grid_resize.discover();
        // the observer callback runs in the same rendering update, before paint
        document.documentElement.classList.remove('midcom-grid-loading');
        // pick up content that is added later (AJAX tabs etc.)
        new MutationObserver(midcom_grid_resize.discover).observe(document.body, {childList: true, subtree: true});
    },
    watch: function(element, options) {
        if (!midcom_grid_resize.observed.has(element)) {
            midcom_grid_resize.observed.add(element);
            midcom_grid_resize.observer.observe(element, options);
        }
    },
    discover: function() {
        const content = document.querySelector(midcom_grid_resize.containment);
        if (content) {
            // use border-box so that changes in the container's scrollbar don't trigger the observer
            midcom_grid_resize.watch(content, {box: 'border-box'});
            [...content.children].forEach(child => midcom_grid_resize.watch(child));
        }
        document.querySelectorAll('.full-width, .fill-height, .crop-height').forEach(item => midcom_grid_resize.watch(item));
        document.querySelectorAll('table.ui-jqgrid-btable').forEach(function(table) {
            if (!midcom_grid_resize.observed.has(table)) {
                midcom_grid_resize.add_header_controls($(table));
                midcom_grid_resize.watch(table);
            }
        });
    },
    add_header_controls: function(grid) {
        grid.jqGrid('setGridParam', {
            onHeaderClick: function(gridstate) {
                $(this).closest('.ui-jqgrid').find('.ui-jqgrid-titlebar-maximize').toggle(gridstate === 'visible');
        }});

        midcom_grid_resize.attach_maximizer(grid.closest('.ui-jqgrid').find('.ui-jqgrid-titlebar'));
    },
    schedule: function() {
        if (!midcom_grid_resize.pending) {
            midcom_grid_resize.pending = true;
            requestAnimationFrame(function() {
                midcom_grid_resize.pending = false;
                midcom_grid_resize.run();
            });
        }
    },
    run: function() {
        if ($('.ui-jqgrid-maximized').length > 0) {
            midcom_grid_resize.maximize_height($('.ui-jqgrid-maximized'));
            midcom_grid_resize.fill_width($('.ui-jqgrid-maximized'));
        } else {
            // crop first, so that fill and grow grids get whatever is left over
            midcom_grid_resize.set_height($('.crop-height'), 'crop');
            midcom_grid_resize.set_height($('.fill-height'), 'fill');
            midcom_grid_resize.set_height($('.grow-height'), 'grow');
            midcom_grid_resize.fill_width($('.full-width'));
        }
    },
    attach_maximizer: function(items) {
        items.each(function() {
            $('<a role="link" class="ui-jqgrid-titlebar-maximize"><span class="fa fa-plus-circle"></span></a>')
                .on('click', function() {
                    var container = $(this).closest('.ui-jqgrid').parent();

                    if (container.hasClass('ui-jqgrid-maximized')) {
                        $(this).find('span').removeClass('fa-minus-circle').addClass('fa-plus-circle');
                        var jqgrid_id = container.find('table.ui-jqgrid-btable').attr('id'),
                            placeholder = $('#maximized_placeholder');

                        try {
                            $("#" + jqgrid_id).jqGrid().setGridHeight(placeholder.data('orig_height'));
                        } catch(e){}

                        container
                            .detach()
                            .removeClass('ui-jqgrid-maximized')
                            .insertBefore(placeholder)
                            .find('.ui-jqgrid-titlebar-close').show();
                        placeholder.remove();
                        //no container is maximized
                        $(midcom_grid_resize.containment).children().removeClass('ui-jqgrid-maximized');
                        $(midcom_grid_resize.containment).find('.ui-jqgrid-titlebar-maximize').show();
                        $(midcom_grid_resize.containment).children().removeClass('ui-jqgrid-maximized-background');
                        $(midcom_grid_resize.containment).css('overflow', 'auto');
                    } else {
                        $(this).find('span').removeClass('fa-plus-circle').addClass('fa-minus-circle')
                        $(midcom_grid_resize.containment).scrollTop(0);
                        $('<div id="maximized_placeholder"></div>')
                            .data('orig_height', container.find('.ui-jqgrid-bdiv').outerHeight())
                            .insertAfter(container);
                        container
                            .detach()
                            .removeClass('ui-jqgrid-maximized-background')
                            .addClass('ui-jqgrid-maximized')
                            .prependTo($(midcom_grid_resize.containment))
                            .find('.ui-jqgrid-titlebar-close').hide();
                        $(midcom_grid_resize.containment).children(':not(:first-child)').addClass('ui-jqgrid-maximized-background');
                        $(midcom_grid_resize.containment).css('overflow', 'hidden');
                    }
                    midcom_grid_resize.schedule();
                })
                .hover(function() {
                    $(this).addClass('ui-state-hover');
                }, function() {
                    $(this).removeClass('ui-state-hover');
                })
                .appendTo($(this));
            if ($(this).closest('.ui-jqgrid').find('.ui-jqgrid-btable').data('maximized')) {
                $(this).find('.ui-jqgrid-titlebar-maximize').trigger('click');
            }
            if ($(this).closest('.ui-jqgrid').find('.ui-jqgrid-btable').is(':hidden')) {
                $(this).find('.ui-jqgrid-titlebar-maximize').hide();
            }
        });
    },
    fill_width: function(items) {
        if (items.length === 0) {
            return;
        }

        var new_width;

        items.each(function(index, item) {
            if (items.hasClass('ui-jqgrid-maximized')) {
                new_width = $(midcom_grid_resize.containment).width();
            } else {
                //calculate for each item separately to take care of floating neighbors
                new_width = $(item).width();
            }
            $(item).find('.ui-jqgrid table.ui-jqgrid-btable').each(function() {
                try {
                    var old_width = $(this).jqGrid().getGridParam('width');
                    if (!$(this).data('resized') || new_width != old_width) {
                        $(this).jqGrid().setGridWidth(new_width);
                        $(this).data('resized', true);
                    }
                } catch(e){}
            });
        });
    },
    set_height: function(items, mode) {
        if (items.length === 0 || $(midcom_grid_resize.containment).length === 0) {
            return;
        }

        var grids_content_height = 0,
            container_height = $(midcom_grid_resize.containment).height(),
            container_nongrid_height = 0,
            grid_heights = {},
            grid_boxes = [],
            grid_minimums = {},
            minimums_total = 0;

        if ($('#org_openpsa_resize_marker_end').length === 0) {
            $(midcom_grid_resize.containment)
                .append('<div id="org_openpsa_resize_marker_end"></div>')
                .prepend('<div id="org_openpsa_resize_marker_start"></div>');
        } else if (!$('#org_openpsa_resize_marker_end').is(':last-child')) {
            // grids are set up while the page is still being parsed, so content can end up after the marker
            $('#org_openpsa_resize_marker_end').appendTo(midcom_grid_resize.containment);
        }
        container_nongrid_height = $('#org_openpsa_resize_marker_end').position().top - $('#org_openpsa_resize_marker_start').position().top;

        items.each(function() {
            var grid_body = $("table.ui-jqgrid-btable", $(this));
            if (grid_body.length > 0) {
                var grid_height = grid_body.parent().parent().height(),
                    content_height = grid_body.outerHeight();
                if (    content_height === 0
                    && (   grid_body.jqGrid('getGridParam', 'datatype') !== 'local'
                        || (   grid_body.jqGrid('getGridParam', 'treeGrid') === true
                            && grid_body.jqGrid('getGridParam', 'treedatatype') !== 'local'))) {
                    content_height = 100;
                }

                if (   grid_body.jqGrid('getGridParam', 'gridstate') === 'visible'
                    && $(this).is(':visible')) {
                    grid_heights[grid_body.attr('id')] = content_height;
                    grid_minimums[grid_body.attr('id')] = (mode === 'grow')
                        ? midcom_grid_resize.get_base_height(grid_body)
                        : midcom_grid_resize.get_minimum_height(grid_body, content_height);
                    minimums_total += grid_minimums[grid_body.attr('id')];
                    grids_content_height += content_height;
                    container_nongrid_height -= grid_height;
                    grid_boxes.push(grid_body.closest('.ui-jqgrid')[0]);
                }
            }
        });

        if (mode === 'crop') {
            // fill and grow grids get only what crop grids don't use, so count them at their minimum
            $('.fill-height, .grow-height').each(function() {
                var grid_body = $("table.ui-jqgrid-btable", $(this));
                if (   grid_body.length > 0
                    && grid_body.jqGrid('getGridParam', 'gridstate') === 'visible'
                    && $(this).is(':visible')) {
                    var minimum = $(this).hasClass('grow-height')
                        ? midcom_grid_resize.get_base_height(grid_body)
                        : midcom_grid_resize.get_minimum_height(grid_body, grid_body.outerHeight());
                    container_nongrid_height -= grid_body.parent().parent().height() - minimum;
                }
            });
        }

        // empty space next to the grids (e.g. when a sibling column is taller) doesn't show up 
        // in the content height, so it has to be added separately
        container_nongrid_height -= midcom_grid_resize.get_unused_space(grid_boxes);

        var available_space = container_height - container_nongrid_height;

        if (   grids_content_height === 0
            || available_space <= minimums_total) {
            if (mode === 'grow') {
                // go back to the original height when there's not enough space left
                $.each(grid_minimums, set_param);
            }
            return;
        }

        if (available_space > grids_content_height && mode === 'crop') {
            $.each(grid_heights, function(grid_id, content_height) {
                set_param(grid_id, content_height);
            });
            return;
        }

        $.each(grid_heights, function(grid_id, content_height) {
            var new_height = available_space * (content_height / grids_content_height);
            if (new_height < grid_minimums[grid_id]) {
                available_space -= grid_minimums[grid_id];
                grids_content_height -= content_height;
                set_param(grid_id, grid_minimums[grid_id]);
                delete grid_heights[grid_id];
            }
        });

        $.each(grid_heights, function(grid_id, content_height) {
            var new_height = Math.floor(available_space * (content_height / grids_content_height));
            set_param(grid_id, new_height);
        });

        function set_param(grid_id, value) {
            let grid = $("#" + grid_id);
            if (grid.parent().parent().height() !== value) {
                try {
                    grid.jqGrid().setGridHeight(value);
                } catch(e){}
                // setGridHeight doesn't refit the columns when the vertical scrollbar
                // appears or disappears, so make fill_width do it
                grid.removeData('resized');
                if (grid.data('vScroll')) {
                    grid.closest(".ui-jqgrid-bdiv").scrollTop(grid.data('vScroll'));
                    grid.removeData('vScroll');
                }
            }
        }
    },
    get_base_height: function(grid_body) {
        // the height the grid was configured with, i.e. before we resized it
        if (grid_body.data('base_height') === undefined) {
            grid_body.data('base_height', parseInt(grid_body.jqGrid('getGridParam', 'height'), 10) || 0);
        }
        return grid_body.data('base_height');
    },
    get_minimum_height: function(grid_body, content_height) {
        const default_minimum = 21,
            rows = grid_body.find('tr:not(.jqgfirstrow)').filter(':visible');

        if (rows.length === 0) {
            return default_minimum;
        }
        const row_height = rows.first().outerHeight();
        if (rows.length === 1) {
            return Math.ceil(row_height);
        }
        // show a bit more than one row, so that it's obvious there is something to scroll to
        return Math.min(content_height, Math.ceil(row_height + 12));
    },
    get_unused_space: function(boxes) {
        const container = document.querySelector(midcom_grid_resize.containment),
            // for each ancestor, the (layout-wise) lowest child that contains one of the boxes
            // we track all ancestors up to containment, since each level may contain unused space
            lowest_child = new Map();
        let total = 0;

        function margin_bottom(el) {
            return el.getBoundingClientRect().bottom + parseFloat(getComputedStyle(el).marginBottom);
        }

        boxes.forEach(function(element) {
            while (element.parentElement && element.parentElement !== container) {
                const current = lowest_child.get(element.parentElement);
                if (!current || margin_bottom(element) > margin_bottom(current)) {
                    lowest_child.set(element.parentElement, element);
                }
                element = element.parentElement;
            }
        });

        lowest_child.forEach(function(element, parent) {
            const parent_style = getComputedStyle(parent),
                element_bottom = element.getBoundingClientRect().bottom;
            let inner_bottom = margin_bottom(element);

            [...parent.children].forEach(function(sibling) {
                if (   sibling !== element
                    && sibling.getClientRects().length > 0
                    && !['absolute', 'fixed'].includes(getComputedStyle(sibling).position)
                    // only siblings below the element count (to take care of e.g. unrelated sidebars)
                    && sibling.getBoundingClientRect().top >= element_bottom - 1) {
                    inner_bottom = Math.max(inner_bottom, margin_bottom(sibling));
                }
            });

            const parent_bottom = parent.getBoundingClientRect().bottom
                - parseFloat(parent_style.borderBottomWidth)
                - parseFloat(parent_style.paddingBottom);

            total += Math.max(0, Math.floor(parent_bottom - inner_bottom));
        });
        return total;
    },
    maximize_height: function(part) {
        var grid = $("table.ui-jqgrid-btable", part),
            part_height = part.outerHeight(true),
            grid_height = grid.parent().parent().outerHeight(),
            new_height = $(midcom_grid_resize.containment).height() + grid_height - part_height;

        if (new_height === grid_height) {
            return;
        }
        try {
            grid.jqGrid().setGridHeight(new_height);
            // see set_height
            grid.removeData('resized');
        }
        catch(e){}
    }
};
if (document.readyState === 'loading') {
    document.documentElement.classList.add('midcom-grid-loading');
}
$(midcom_grid_resize.init);

const midcom_grid_editable = {
    grid_id: '',
    last_added_row: 0,
    default_options: {
        keys: true,
        afterrestorefunc: function(id) {
            midcom_grid_editable.toggle(id, false);
            // rows that were never saved have nothing to go back to
            if (String(id).startsWith('new_')) {
                $('#' + midcom_grid_editable.grid_id).jqGrid('delRowData', id);
                midcom_grid_editable.toggle_mouselistener();
            }
        },
        aftersavefunc: function(id, response) {
            //if saved row was new_... then refresh tr-id
            if (response.responseText !== undefined) {
                var return_values = JSON.parse(response.responseText),
                    oldId = return_values.oldid;
                if (oldId.substring(0, 4) === 'new_') {
                    var pos = $('#' + midcom_grid_editable.grid_id + ' tr[id="' + oldId + '"]').prevAll().length,
                        newrow = $('#' + oldId);
                    id = return_values.id;

                    midcom_grid_editable.saveSingleItemPosition(id, pos);

                    newrow.attr('id', id);
                    newrow.find('.row_edit, .row_save, .row_cancel, .row_delete').attr('data-row-id', id);
                }
            }

            midcom_grid_editable.toggle(id, false);
        },
        oneditfunc: function(id) {
            midcom_grid_editable.toggle(id, true);
        },
        successfunc: function(data) {
            var return_values = JSON.parse(data.responseText);
            return [true, return_values, return_values.id];
        },
        enable_sorting: false,
        enable_create: true
    },
    toggle: function(id, edit_mode) {
        $("#" + id).find(".row_edit, .row_delete").toggleClass('hidden', edit_mode);
        $("#" + id).find(".row_save, .row_cancel").toggleClass('hidden', !edit_mode);
        $('#' + id).toggleClass('jqgrid-editing', edit_mode);

        this.toggle_mouselistener();
    },

    enable_inline: function (grid_id, custom_options) {
        var lastsel,
            self = this;
        self.options = $.extend({}, self.default_options, custom_options);
        self.grid_id = grid_id;
        $('#' + grid_id).jqGrid('setGridParam', {
            // jqgrid only ignores links if they are the event target themselves (i.e. not for icons inside of links)
            beforeSelectRow: function(id, e) {
                return !e.target.closest('a');
            },
            onSelectRow: function(id, status, e) {
                // right clicks don't trigger beforeSelectRow
                if (e?.target?.closest('a')) {
                    return;
                }
                if (id && id !== lastsel) {
                    $('#' + id).restoreRow(lastsel);
                    lastsel = id;
                }
                if (!$('#' + id).hasClass('jqgrid-editing')) {
                    self.editRow(id);
                }
            }
        });

        self.add_inline_controls();
        
        if (self.options.enable_create) {
            self.add_create_button();
        }

        if (self.options.enable_sorting) {
            $('#' + grid_id)
                .on("sortstop", function() {
                    self.refreshItemPositions();
                    //Refresh the rows alternately with the style from the class even
                    $(this).find("tbody tr.jqgrow").removeClass('even');
                    $(this).find("tbody tr.jqgrow:visible").odd().addClass('even');
                })
                .jqGrid("sortableRows", {helper: "clone"});
        }
    },
    add_create_button: function() {
        $('#' + this.grid_id)
            .jqGrid('navGrid', "#p_" + this.grid_id, {add: false, del: false, refresh: false, edit: false, search: false})
            .jqGrid('navButtonAdd', "#p_" + this.grid_id, {
                caption: this.options.button_label || '',
                buttonicon: "fa-plus",
                onClickButton: () => this.add_row()
            });
    },
    add_row: function() {
        const new_id = 'new_' + this.last_added_row++,
            params = {};

        if (this.options.enable_sorting) {
            params.position = $('#' + this.grid_id + ' td[aria-describedby="invoice_items_position"]').length + 1;
        }
        //create new row; now with a position-value
        $('#' + this.grid_id).jqGrid('addRowData', new_id, params, 'last');

        this.render_buttons(new_id);
        this.editRow(new_id);
        $('#' + new_id)
            .find('textarea, input[type="text"]').filter(':visible').first().trigger('focus');
    },
    /**
     * This function works only if enable_sorting is set true
     */
    toggle_mouselistener: function() {
        if (this.options.enable_sorting) {
            var isEdit = $('#' + this.grid_id + ' tr.jqgrid-editing').length > 0;

            if (isEdit) {
                $('#' + this.grid_id).sortable("disable");
                $('#' + this.grid_id + ' tbody > .jqgrow').enableSelection();
            } else {
                $('#' + this.grid_id).sortable("enable");
                $('#' + this.grid_id + ' tbody > .jqgrow').disableSelection();
            }
        }
    },
    editRow: function(id) {
        $('#' + this.grid_id).jqGrid('editRow', id, this.options);
        $('#cancel_button_' + id).closest("tr")
            .find('textarea, input[type="text"]').filter(':visible').first().focus();
    },
    saveRow: function(id) {
        $('#' + this.grid_id).jqGrid('saveRow', id, this.options);
    },
    restoreRow: function(id) {
        $('#' + this.grid_id).jqGrid('restoreRow', id, this.options);
    },
    deleteRow: function(id) {
        var edit_url = $('#' + this.grid_id).jqGrid('getGridParam', 'editurl'),
            rowdata = $('#' + this.grid_id).jqGrid('getRowData', id),
            self = this,
            callAfterSave = function() {
                $('#' + self.grid_id).jqGrid('delRowData', id);
                if (typeof self.options.afterdeletefunc === 'function') {
                    self.options.afterdeletefunc();
                }
                if (self.options.enable_sorting) {
                    self.refreshItemPositions();
                }
            };
        rowdata.oper = 'del';

        if (rowdata.id == '') {
            callAfterSave();
        } else {
            $.post(edit_url, rowdata, function() {
                callAfterSave();
            });
        }
    },
    refreshItemPositions: function() {
        var self = this;
        $('#' + this.grid_id + ' td[aria-describedby="invoice_items_position"]').each(function(index) {
            var idx = index + 1,
                oldPos = parseInt($(this).text()),
                trId = this.parentNode.id;

            if (idx !== oldPos) {
                // Set new Position-Number in this td
                $(this).html(idx);

                if (trId.substring(0, 4) !== 'new_') {
                    self.saveSingleItemPosition(trId, idx);
                }
            }
        });
    },
    saveSingleItemPosition: function(id, pos) {
        $.ajax({
            type: 'POST',
            url: this.options.position_url,
            data: {id: id, position: pos}
        });
    },
    render_buttons: function(rowid) {
        var be = "<i class='row_button row_edit fa fa-pencil' data-row-id='" + rowid + "'></i>",
            bs = "<i class='row_button row_save hidden fa fa-check' data-row-id='" + rowid + "'></i>",
            bc = "<i class='row_button row_cancel hidden fa fa-ban' data-row-id='" + rowid + "'></i>",
            bd = "<i class='row_button row_delete fa fa-trash' data-row-id='" + rowid + "'></i>";
        $("#" + this.grid_id).jqGrid('setRowData', rowid, {actions: be + bs + bc + bd});
    },
    add_inline_controls: function() {
        var rowids = $("#" + this.grid_id).jqGrid('getDataIDs'),
            self = this,
            i;

        for (i = 0; i < rowids.length; i++) {
            this.render_buttons(rowids[i]);
        }

        $("#" + this.grid_id).on('click', ".row_edit", function() {
            self.editRow(this.dataset.rowId);
        });
        $("#" + this.grid_id).on('click', ".row_delete", function(e) {
            e.stopPropagation();
            self.deleteRow(this.dataset.rowId);
        });
        $("#" + this.grid_id).on('click', ".row_save", function(e) {
            e.stopPropagation();
            self.saveRow(this.dataset.rowId);
        });
        $("#" + this.grid_id).on('click', ".row_cancel", function(e) {
            e.stopPropagation();
            self.restoreRow(this.dataset.rowId);
        });
    }
};

const midcom_grid_footer = {
    set_field: function(grid_id, colname, operation) {
        let footerdata = {};
        footerdata[colname] = $('#' + grid_id).jqGrid('getCol', colname, false, operation);
        $('#' + grid_id).jqGrid('footerData', 'set', footerdata);
    }
};

const midcom_grid_helper = {
    event_handler_added: false,
    active_grids: [],
    maximized_grid: '',
    bind_grouping_switch: function(grid_id) {
        var grid = $("#" + grid_id),
            group_conf = grid.jqGrid('getGridParam', 'groupingView'),
            active = grid.jqGrid('getGridParam', 'grouping'),
            expand = false,
            toggle = $('<input type="button" value="-">')
                .on('click', function() {
                    var idPrefix = grid_id + "ghead_0_";

                    grid.find('.jqgroup').each(function(index, element) {
                        if (   (!expand && $(element).find('.tree-wrap').hasClass(group_conf.minusicon))
                            || (expand && $(element).find('.tree-wrap').hasClass(group_conf.plusicon))) {
                                     grid.jqGrid('groupingToggle', idPrefix + index);
                        }
                    });
                    expand = !expand;
                    toggle.val(expand ? '+' : '-');
                });

        $("#chgrouping_" + grid_id)
            .val((active) ? group_conf.groupField[0] : 'clear')
            .on('change', function() {
                var selection = $(this).val(),
                    previous = group_conf.groupField[0];

                if (selection) {
                    if (selection == "clear") {
                        grid.jqGrid('groupingRemove', true);
                    } else {
                        grid.jqGrid('groupingGroupBy', selection);
                    }

                    if (   selection !== previous
                        && !$(this).find('[value="' + previous + '"]').data('hidden')) {
                        // Workaround for https://github.com/tonytomov/jqGrid/issues/431
                        grid.jqGrid('showCol', previous);
                    }
                }
            })
            .after(toggle);
    },
    setup_grid: function (grid_id, config_orig) {
        var identifier = 'openpsa-jqgrid#' + grid_id,
            saved_values = {},
            config = $.extend(true, {}, config_orig);

        if (   typeof window.localStorage !== 'undefined'
            && window.localStorage) {
            midcom_grid_helper.active_grids.push(grid_id);
            saved_values = JSON.parse(window.localStorage.getItem(identifier));
            if (saved_values) {
                if (typeof saved_values.custom_keys !== 'undefined') {
                    var keys = saved_values.custom_keys;
                    delete saved_values.custom_keys;
                    $('#' + grid_id).data('vScroll', keys.vScroll);

                    //only allow one maximized
                    if (keys.maximized && midcom_grid_helper.maximized_grid == '') {
                        midcom_grid_helper.maximized_grid = grid_id;
                    } else {
                        keys.maximized = false;
                    }
                    $('#' + grid_id).data('maximized', keys.maximized);
                }
                config = $.extend(config, saved_values);
            }
            if (config.data) {
                // if data was removed since last visit, decrease page number
                if (config.data.length <= (config.rowNum * config.page)) {
                    config.page = Math.ceil(config.data.length / config.rowNum);
                }
                // if data was added to grid that was empty on last visit, increase page number
                else if (config.page === 0) {
                    config.page = 1;
                }
            }
            if (midcom_grid_helper.event_handler_added === false) {
                $(window).on('unload', midcom_grid_helper.save_grid_data);
                midcom_grid_helper.event_handler_added = true;
            }
        }

        try {
            $('#' + grid_id).jqGrid(config);
        } catch (exception) {
            if (!$.isEmptyObject(saved_values)) {
                $('#' + grid_id).jqGrid('GridUnload');
                $('#' + grid_id).jqGrid(config_orig);
            } else {
                throw exception;
            }
        }
        // start observing right away: setup runs inline while the page is parsed, and
        // the browser may paint before DOM ready (and with it the MutationObserver)
        midcom_grid_resize.discover();
    },
    save_grid_data: function() {
        var grid_maximized = false;
        midcom_grid_helper.active_grids.forEach(function(grid_id) {
            if (typeof $('#' + grid_id).jqGrid === 'undefined') {
                return;
            }
            var identifier = 'openpsa-jqgrid#' + grid_id,
                grid = $('#' + grid_id),
                data = {
                    page: grid.jqGrid('getGridParam', 'page'),
                    sortname: grid.jqGrid('getGridParam', 'sortname'),
                    sortorder: grid.jqGrid('getGridParam', 'sortorder'),
                    hiddengrid: grid.closest('.ui-jqgrid-view').find('.ui-jqgrid-titlebar-close .ui-icon').hasClass('ui-icon-circle-triangle-s'),
                    custom_keys: {
                        vScroll: grid.closest(".ui-jqgrid-bdiv").scrollTop(),
                        //only allow one maximized
                        maximized: (grid.closest('.ui-jqgrid-maximized').length > 0) && (grid_maximized == grid_id || grid_maximized == false)
                    }
                };

            if ($("#chgrouping_" + grid_id).length > 0) {
                data.grouping = grid.jqGrid('getGridParam', 'grouping');
                data.groupingView = grid.jqGrid('getGridParam', 'groupingView');

                delete data.groupingView.groups;
                delete data.groupingView.lastvalues;
            }

            if (data.custom_keys.maximized) {
                grid_maximized = grid_id;
            }

            if (   grid.jqGrid('getGridParam', 'scroll') === 1
                && data.custom_keys.vScroll < grid.height()) {
                data.page = 1;
            }
            window.localStorage.setItem(identifier, JSON.stringify(data));
        });
    }
};

const midcom_grid_csv = {
    configs: {},
    separator: ';',
    add: function (config) {
        this.configs[config.id] = config;

        $('button#' + config.id + '_export').on('click', function(e) {
            midcom_grid_csv.prepare_data(config);
            e.preventDefault();
        });
    },
    prepare_data: function(config) {
        var rows = $('#' + config.id).jqGrid('getRowData'),
            field,
            data = '';

        function trim(input) {
            let sepExp = new RegExp(midcom_grid_csv.separator),
                converted = input
                .replace(/\n|\r/g, " ") // remove line breaks
                .replace(/\s+/g, " ") // Shorten long whitespace
                .replace(/^\s+/g, "") // strip leading ws
                .replace(/\s+$/g, "") // strip trailing ws
                .replace(/<\/?([a-z][a-z0-9]*)\b[^>]*>/gi, ''); //strip HTML tags

            if (converted.match(sepExp)) {
                return '"' + converted + '"';
            }
            return converted;
        }

        for (field in config.fields) {
            data += trim(config.fields[field]) + this.separator;
        }

        data += '\n';

        rows.forEach(function(row) {
            for (field in config.fields) {
                if (typeof row[field] !== 'undefined') {
                    data += trim(row[field]) + midcom_grid_csv.separator;
                }
            }
            data += '\n';
        });

        var blob = new Blob([data], {type: "application/csv;charset=utf-8"});
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = config.filename + '.csv';
        a.click();
        // free memory after dl
        setTimeout(() => URL.revokeObjectURL(a.href), 40000);
    }
};

const midcom_grid_batch_processing = {
    initialize: function(config) {
        $('#form_' + config.id).hide();

        var widgets_to_add = [],
            label = config.submit || 'Go',
            actions = Object.keys(config.options),
            //build action form and associated widgets
            html = '<div class="action_select_div" id="' + config.id + '_batch">';

        if (actions.length === 1) {
            var option = config.options[actions[0]];
            html += '<input type="hidden" name="action" value="' + actions[0] + '" />';
            html += '<button>' + (option.icon ? '<i class="fa fa-' + option.icon + '"></i> ' : '') + option.label + '</button></div>';
        } else {
            html += '<select id="' + config.id + '_batch_select" class="action_select" name="action" size="1">';

            $.each(config.options, function(key, value) {
                html += '<option value="' + key + '" >' + value.label + '</option>';
                if (typeof value.widget_config !== 'undefined') {
                    var widget_id = config.id + '__' + key;
                    widgets_to_add.push({id: widget_id, insertAfter: '#' + config.id + '_batch_select', widget_config: value.widget_config});
                }
            });
            html += '</select><input type="submit" name="send" value="' + label + '" style="display: none" /></div>';
        }
        $(html).appendTo($('#form_' + config.id));

        widgets_to_add.forEach(function(widget_conf) {
            midcom_helper_datamanager2_autocomplete.create_widget(widget_conf);
        });

        $('#' + config.id + '_batch_select').on('change', function(event) {
            var selected_option = $(event.target).val();
            if (selected_option === 'none') {
                $(event.target).nextAll('input[type="submit"]').hide();
            } else {
                $(event.target).nextAll('input[type="submit"]').show();
                if (config.options[selected_option].dialog_url) {
                    $("#form_" + config.id).submit();
                }
            }
            
            $('#' + config.id + '_batch .ui-autocomplete-input').hide();
            $('#' + config.id + '_batch').css('display', 'inline');
            $('#' + config.id + '__' + selected_option + '_search_input').show();
        });

        //hook action select into grid so that it'll get shown when necessary
        $('#' + config.id).jqGrid('setGridParam', {
            onSelectRow: function(id, selected, event) {
                if ($('#' + config.id).jqGrid('getGridParam', 'selarrrow').length === 0) {
                    $('#' + config.id + '_batch').parent().hide();
                } else {
                    $('#' + config.id + '_batch').parent().show();
                }

                if (selected && event.hasOwnProperty('originalEvent') && event.originalEvent.shiftKey) {

                    function shift_select(rows) {
                        let started = false;
                        rows.get().reverse().forEach(function(row) {
                            if (started) {
                                if (!$(row).hasClass('ui-state-highlight')) {
                                    $(row).find('td.td_cbox input').trigger('click');
                                }
                            } else {
                                started = $(row).hasClass('ui-state-highlight');
                            }
                        });
                    }

                    let clicked_row = $('#' + config.id + ' tr#' + id);
                    if (clicked_row.prevAll('.ui-state-highlight').length > 0) {
                        shift_select(clicked_row.prevAll(':not(.jqgroup)'));
                    } else if (clicked_row.nextAll('.ui-state-highlight').length > 0) {
                        shift_select(clicked_row.nextAll(':not(.jqgroup)'));
                    }
                }
            },
            onSelectAll: function(rowids, status) {
                if (!status) {
                    $('#' + config.id + '_batch').parent().hide();
                } else {
                    $('#' + config.id + '_batch').parent().show();
                }
            }
        });
        
        // We use regular post instead of ajax to get browser's busy indicator
        $("#form_" + config.id).on('submit', function(event) {
            var action = $(this).find('[name="action"]').val();
            if (config.options[action].dialog_url) {
                event.preventDefault();
                var url = config.options[action].dialog_url + '?entries=' + $("#" + config.id).jqGrid('getGridParam', 'selarrrow').join(',');
                create_dialog($(this).find('button, input[type="submit"]'), config.options[action].label, url);
                return;
            }

            function add_array(field, data) {
                for (var i = 0; i < data.length; i++) {
                    $('<input type="hidden" name="' + field + '[]" value="' + data[i] + '" />')
                        .appendTo('#form_' + config.id);
                }
            }
            add_array('entries', $("#" + config.id).jqGrid('getGridParam', 'selarrrow'));

            var autocomplete = $("#" + config.id + '__' + action + '_selection');

            if (autocomplete.length > 0 && autocomplete.val().length) {
                add_array('selection', JSON.parse(autocomplete.val()));
            } else if (config.options[action].value) {
                $('<input type="hidden" name="value" value="' + config.options[action].value + '" />')
                    .appendTo('#form_' + config.id);
            }
        });
    }
};

const midcom_grid_row_actions = {
    update_totals: function(table, config) {
        var total = 0,
            row_sum,
            totals_field = table.closest('.ui-jqgrid-view').find('.ui-jqgrid-ftable .' + config.totals_field);

        table.find('tbody tr').not('.jqgfirstrow').each(function() {
            row_sum = parseFloat($(this).find('.' + config.totals_field).prev().text());
            if (isNaN(row_sum)) {
                return;
            }

            total += row_sum;
        });

        totals_field.text($.fn.fmatter.number(total, $.jgrid.locales[$.jgrid.defaults.locale].formatter));
    },

    process: function(button, action, config) {
        button.attr('disabled', 'disabled');
        var id = button.parent().parent().attr('id');
        $.post(config.url + action + '/', {id: id}, function(data) {
            if (data.success !== false) {
                var old_grid = button.closest('.ui-jqgrid-btable'),
                    regex = new RegExp(data.old_status),
                    row_data = old_grid.getRowData(id),
                    new_grid = $('#' + old_grid.attr('id').replace(regex, data.new_status));

                old_grid.delRowData(id);
                midcom_grid_row_actions.update_totals(old_grid, config);

                if (new_grid.length < 1) {
                    // Grid is not present yet, reload
                    window.location.reload();
                    return;
                }

                if (new_grid.jqGrid('getGridParam', 'datatype') === 'local') {
                    row_data.action = data.action;
                    data.updated.forEach(function(item) {
                        row_data[item[0]] = item[1];
                    });
                    new_grid.addRowData(row_data.id, row_data, "last");
                    midcom_grid_row_actions.update_totals(new_grid, config);
                } else {
                    new_grid.trigger('reloadGrid');
                }
            }

            data.messages.forEach(function(message) {
                $.midcom_services_uimessage_add(message);
            });
        })
            .fail(function(response) {
                if (response.status === 403) {
                    // most probably our login session expired. reload
                    location.href = location.href;
                } else {
                    $.midcom_services_uimessage_add({
                        type: 'error',
                        title: response.statusText,
                        message: response.responseText
                    });
                }
            });
    },

    init: function(config) {
        config.actions.forEach(function(action) {
            $('#' + config.identifier + '.ui-jqgrid-btable')
                .on('click', 'button.' + action, function() {
                    midcom_grid_row_actions.process($(this), action, config);
                });
        });
    }
};
