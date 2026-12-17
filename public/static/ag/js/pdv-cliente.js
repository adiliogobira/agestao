/*!
 * PDV — vínculo do cliente à venda: busca, nota por e-mail e forma de atendimento (balcão ou entrega).
 * Os campos (cliente_id, enviar_nota_email, tipo_atendimento) seguem no POST de sale_new.
 * Depende de jQuery e ag.js. Reage ao evento 'pdv:reset' disparado por pdv.js ao concluir a venda.
 */
(function ($, AG) {
    'use strict';

    $(function () {
        var $form = $('#sale-form');
        var $search = $('#customer-search');
        if (!$form.length || !$search.length) return;

        var $suggestions = $('#customer-suggestions');
        var $picker = $('#customer-picker');
        var $selected = $('#customer-selected');
        var $options = $('#customer-options');
        var $id = $('#cliente-id');
        var $mail = $('#enviar-nota-email');
        var $balcao = $('#tipo-balcao');
        var $entrega = $('#tipo-entrega');
        var endpoint = $search.attr('data-url');

        var timer = null;
        var request = null;

        function docLine(c) {
            return [c.cpf, c.email].filter(Boolean).join(' · ');
        }

        /* ---------- Busca ---------- */
        function closeSuggestions() {
            $suggestions.addClass('d-none').empty();
        }

        function renderSuggestions(list) {
            $suggestions.empty().removeClass('d-none');
            if (!list || !list.length) {
                $suggestions.append($('<div class="list-group-item text-secondary">').text('Nenhum cliente encontrado.'));
                return;
            }
            list.forEach(function (c) {
                var $btn = $('<button type="button" class="list-group-item list-group-item-action">');
                $btn.append(
                    $('<span class="fw-semibold d-block">').text(c.nome),
                    $('<small class="text-secondary">').text(docLine(c))
                );
                $btn.on('click', function () { selectCustomer(c); });
                $suggestions.append($btn);
            });
        }

        function search(q) {
            if (request) request.abort();
            request = $.getJSON(endpoint, { q: q })
                .done(renderSuggestions)
                .fail(function (xhr, status) {
                    if (status === 'abort') return;
                    closeSuggestions();
                    AG.showError('Não foi possível buscar clientes. Verifique sua conexão e tente novamente.', null, 'Erro na busca');
                });
        }

        $search.on('input', function () {
            var q = this.value.trim();
            clearTimeout(timer);
            if (q.length < 2) {
                if (request) request.abort();
                closeSuggestions();
                return;
            }
            timer = setTimeout(function () { search(q); }, 250);
        });

        $search.on('keydown', function (e) {
            if (e.key === 'Escape') closeSuggestions();
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('#customer-search, #customer-suggestions').length) closeSuggestions();
        });

        /* ---------- Estados ---------- */
        function setAtendimento(hasAddress, hasCustomer) {
            $entrega.prop('disabled', !hasAddress);
            $balcao.prop('checked', true);
            $('#customer-address').toggleClass('d-none', !hasAddress);
            $('#customer-no-address').toggleClass('d-none', !hasCustomer || hasAddress);
            $('#entrega-hint').toggleClass('d-none', hasAddress && hasCustomer)
                .text(hasCustomer
                    ? 'Escolha Entrega para enviar ao endereço do cliente.'
                    : 'Venda para consumidor final: retirada no balcão.');
        }

        function selectCustomer(c) {
            $id.val(c.id);
            $('#customer-name').text(c.nome);
            $('#customer-doc').text(docLine(c));

            // Nota por e-mail: vem marcada se o cliente aceita receber; desabilitada sem e-mail.
            var hasEmail = !!c.email;
            $mail.prop({ disabled: !hasEmail, checked: hasEmail && !!c.receber_email });
            $('#customer-email').text(hasEmail ? c.email : '');
            $('#customer-no-email').toggleClass('d-none', hasEmail);

            // Entrega: só com endereço de entrega cadastrado.
            var hasAddress = !!c.endereco;
            $('#customer-address').text(hasAddress ? c.endereco : '');
            setAtendimento(hasAddress, true);

            $picker.addClass('d-none');
            $selected.removeClass('d-none');
            $options.removeClass('d-none');
            $('#customer-mode').text('Cliente vinculado').removeClass('text-secondary').addClass('text-success');

            $search.val('');
            closeSuggestions();
        }

        function clearCustomer() {
            $id.val('');
            $mail.prop({ checked: false, disabled: true });
            $('#customer-name, #customer-doc, #customer-email, #customer-address').text('');
            $('#customer-no-email').addClass('d-none');
            $selected.addClass('d-none');
            $options.addClass('d-none');
            $picker.removeClass('d-none');
            $('#customer-mode').text('Consumidor final').removeClass('text-success').addClass('text-secondary');
            setAtendimento(false, false);
            $search.val('');
            closeSuggestions();
        }

        $('#customer-clear').on('click', function () {
            clearCustomer();
            $search.trigger('focus');
        });

        $form.on('pdv:reset', clearCustomer);

        clearCustomer();
    });
})(window.jQuery, window.AG);
