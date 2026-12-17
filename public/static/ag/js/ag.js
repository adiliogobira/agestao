/*!
 * AG Gestão Comercial — camada de interação (jQuery + Bootstrap 5)
 *
 *  - AG.toast(msg, tipo)        notificação de sucesso/aviso
 *  - AG.showError(msg, erros)   modal de erro (com lista opcional de campos)
 *  - form[data-ajax]            envia o formulário via AJAX e espera JSON
 *                               (sucesso -> toast, erro -> modal)
 *  - [data-table-filter]        filtra linhas de uma tabela (tr[data-search])
 */
(function ($, bootstrap) {
    'use strict';

    var AG = window.AG = window.AG || {};

    var TOAST_STYLES = {
        success: { bg: 'text-bg-success', icon: 'bi-check-circle-fill', close: 'btn-close-white' },
        danger:  { bg: 'text-bg-danger',  icon: 'bi-x-octagon-fill',    close: 'btn-close-white' },
        warning: { bg: 'text-bg-warning', icon: 'bi-exclamation-triangle-fill', close: '' },
        info:    { bg: 'text-bg-info',    icon: 'bi-info-circle-fill',  close: '' }
    };

    /* ---------- Toast ---------- */
    AG.toast = function (message, type, delay) {
        var style = TOAST_STYLES[type] || TOAST_STYLES.success;
        var $toast = $(
            '<div class="toast align-items-center border-0 ' + style.bg + '" role="status" aria-live="polite" aria-atomic="true">' +
                '<div class="d-flex">' +
                    '<div class="toast-body d-flex align-items-center gap-2 fw-medium">' +
                        '<i class="bi ' + style.icon + ' fs-5"></i><span class="js-msg"></span>' +
                    '</div>' +
                    '<button type="button" class="btn-close ' + style.close + ' me-2 m-auto" data-bs-dismiss="toast" aria-label="Fechar"></button>' +
                '</div>' +
            '</div>'
        );
        $toast.find('.js-msg').text(message);
        $('#agToasts').append($toast);
        $toast[0].addEventListener('hidden.bs.toast', function () { $toast.remove(); });
        new bootstrap.Toast($toast[0], { delay: delay || 3800 }).show();
        return $toast;
    };

    /* ---------- Modal de erro ---------- */
    AG.showError = function (message, errors, title) {
        $('#agErrorTitle').text(title || 'Não foi possível concluir');
        $('#agErrorMessage').text(message || 'Ocorreu um erro inesperado. Tente novamente.');

        var $list = $('#agErrorList').empty();
        var items = errors ? Object.keys(errors).map(function (k) { return errors[k]; }) : [];
        $list.toggleClass('d-none', items.length === 0);
        items.forEach(function (text) { $list.append($('<li>').text(text)); });

        bootstrap.Modal.getOrCreateInstance($('#agErrorModal')[0]).show();
    };

    /* ---------- Estado de carregamento em botões ---------- */
    AG.setBusy = function ($btn, busy) {
        if (busy) {
            $btn.data('ag-label', $btn.html())
                .prop('disabled', true)
                .html('<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Aguarde…');
        } else {
            $btn.prop('disabled', false).html($btn.data('ag-label'));
        }
    };

    /* ---------- Interpretação de falhas de rede / sessão ---------- */
    function describeFailure(xhr, textStatus) {
        var res = xhr.responseJSON || {};

        if (xhr.status === 0) {
            return { message: 'Sem conexão com o servidor. Verifique sua internet e tente novamente.' };
        }
        // Redirecionamento para o login devolve HTML onde esperávamos JSON
        if (textStatus === 'parsererror' || xhr.status === 401) {
            return { title: 'Sessão expirada', message: 'Sua sessão pode ter expirado. Atualize a página e faça login novamente.' };
        }
        return { message: res.message, errors: res.errors };
    }

    /* ---------- Formulários AJAX ---------- */
    $(document).on('submit', 'form[data-ajax]', function (event) {
        event.preventDefault();

        var form = this;
        var $form = $(this);
        if ($form.data('ag-busy')) return;
        if (!form.checkValidity()) { form.reportValidity(); return; }

        var $btn = $form.find('[type="submit"]').first();
        $form.data('ag-busy', true);
        AG.setBusy($btn, true);

        $.ajax({
            url: $form.attr('action') || window.location.href,
            method: 'POST',
            data: new FormData(form),
            processData: false,
            contentType: false,
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
        .done(function (res) {
            AG.toast(res.message || 'Operação realizada com sucesso.', 'success');
            $form.trigger('ag:success', [res]);
            if ($form.is('[data-reset]')) form.reset();
            if (res.redirect) {
                window.setTimeout(function () { window.location.href = res.redirect; }, 900);
            }
        })
        .fail(function (xhr, textStatus) {
            var info = describeFailure(xhr, textStatus);
            $form.trigger('ag:error', [info]);
            AG.showError(info.message, info.errors, info.title);
        })
        .always(function () {
            $form.data('ag-busy', false);
            AG.setBusy($btn, false);
        });
    });

    /* ---------- Filtro de tabelas ---------- */
    $(document).on('input', '[data-table-filter]', function () {
        var q = this.value.trim().toLowerCase();
        $($(this).attr('data-table-filter')).find('tbody tr[data-search]').each(function () {
            $(this).toggle(q === '' || String($(this).attr('data-search')).indexOf(q) !== -1);
        });
    });

    /* ---------- Tema claro/escuro ---------- */
    function currentTheme() {
        return document.documentElement.getAttribute('data-bs-theme') || 'light';
    }
    function syncThemeIcon() {
        $('#agThemeToggle i').attr('class', 'bi ' + (currentTheme() === 'dark' ? 'bi-sun' : 'bi-moon-stars'));
    }
    $(document).on('click', '#agThemeToggle', function () {
        var next = currentTheme() === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-bs-theme', next);
        try { localStorage.setItem('ag-theme', next); } catch (e) { /* modo privado */ }
        syncThemeIcon();
    });

    /* ---------- Inicialização ---------- */
    $(function () {
        syncThemeIcon();

        // Mensagens flash do servidor viram toast
        $('[data-ag-flash]').each(function () {
            AG.toast($(this).attr('data-ag-flash'), 'success');
        });

        // Erros renderizados pelo servidor (ex.: login) viram modal
        $('[data-ag-error]').each(function () {
            AG.showError($(this).attr('data-ag-error'), null, 'Falha ao entrar');
        });
    });

    window.AG = AG;
})(window.jQuery, window.bootstrap);
