(function ($) {
    'use strict';

    var formId   = null;
    var acfCache = [];

    function loadFields() {
        formId = $('#gfacf-form').val();
        if ( ! formId ) {
            $('#gfacf-wrap').hide();
            return;
        }

        var postType = $('#gfacf-pt').val();

        $.post(GFACFMap.ajax, {
            action : 'gfacf_acf_fields',
            nonce  : GFACFMap.nonce,
            post_type: postType
        }, function (res) {
            if ( ! res.success ) return;
            acfCache = res.data;
            loadGFFields();
        });
    }

    function loadGFFields() {
        $.post(GFACFMap.ajax, {
            action  : 'gfacf_form_fields',
            nonce   : GFACFMap.nonce,
            form_id : formId
        }, function (res) {
            if ( ! res.success ) return;
            renderRows( res.data.fields, res.data.mapped );
        });
    }

    function renderRows( gfFields, mapped ) {
        var html = '';

        gfFields.forEach(function (field) {
            var sel = '<select data-id="' + esc(field.id) + '" data-label="' + esc(field.label) + '">';
            sel += '<option value="">— Do not map —</option>';

            acfCache.forEach(function (acf) {
                var selected = ( mapped[field.id] === acf.key ) ? ' selected' : '';
                sel += '<option value="' + esc(acf.key) + '" data-name="' + esc(acf.name) + '"' + selected + '>';
                sel += esc(acf.label) + ' (' + esc(acf.name) + ')';
                sel += '</option>';
            });

            sel += '</select>';

            html += '<tr>';
            html += '<td><strong>' + esc(field.label) + '</strong><br>';
            html += '<small style="color:#999;">ID: ' + esc(field.id) + ' &nbsp;|&nbsp; Type: ' + esc(field.type) + '</small></td>';
            html += '<td>' + sel + '</td>';
            html += '</tr>';
        });

        $('#gfacf-rows').html( html );
        $('#gfacf-wrap').show();
        $('#gfacf-msg').hide();
    }

    function esc( str ) {
        return $('<div>').text( String(str) ).html();
    }

    $('#gfacf-form').on('change', loadFields);
    $('#gfacf-pt').on('change', function () {
        if ( formId ) loadFields();
    });

    $('#gfacf-save').on('click', function () {
        if ( ! formId ) return;

        var mappings = [];

        $('#gfacf-rows select').each(function () {
            var key = $(this).val();
            if ( ! key ) return;
            mappings.push({
                gf_field_id   : $(this).data('id'),
                gf_field_label: $(this).data('label'),
                acf_field_key : key,
                acf_field_name: $(this).find('option:selected').data('name'),
                post_type     : $('#gfacf-pt').val()
            });
        });

        $.post(GFACFMap.ajax, {
            action  : 'gfacf_save',
            nonce   : GFACFMap.nonce,
            form_id : formId,
            mappings: mappings
        }, function (res) {
            if ( res.success ) {
                $('#gfacf-msg').show().delay(3000).fadeOut();
            }
        });
    });

})(jQuery);
