/*!
 * PDV — busca de produtos, carrinho, pagamentos e finalização via AJAX.
 * Depende de ag.js (AG.toast, AG.showError, AG.setBusy).
 */
(function ($, AG) {
    'use strict';

    $(function () {
        var $form = $('#sale-form');
        if (!$form.length) return;

        var $search = $('#product-search');
        var $suggestions = $('#suggestions');
        var $items = $('#sale-items tbody');
        var $payments = $('#payments');
        var $finalize = $('#finalize');
        var $desconto = $('#desconto');
        var endpoint = $search.attr('data-url');

        var timer = null;
        var request = null;
        var money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

        function round2(v) { return Math.round(v * 100) / 100; }
        function num(v) {
            var n = parseFloat(String(v).replace(',', '.'));
            return isNaN(n) ? 0 : n;
        }

        /* ---------- Cálculos ---------- */
        function lineTotal($row) {
            return round2(num($row.attr('data-unit')) * num($row.find('.js-qty').val()));
        }
        function subtotal() {
            var s = 0;
            $items.children('tr').each(function () { s += lineTotal($(this)); });
            return round2(s);
        }
        function total() {
            return Math.max(0, round2(subtotal() - Math.max(0, num($desconto.val()))));
        }
        function paid() {
            var s = 0;
            $payments.find('.js-pay-value').each(function () { s += num(this.value); });
            return round2(s);
        }
        function hasInvalidQty() {
            return $items.find('.js-qty').filter(function () { return !(num(this.value) > 0); }).length > 0;
        }

        /* ---------- Pagamento único acompanha o total ---------- */
        function syncSinglePayment() {
            var $rows = $payments.children('.js-pay-row');
            if ($rows.length !== 1) return;
            var $value = $rows.find('.js-pay-value');
            if ($value.data('touched')) return;
            $value.val(total() > 0 ? total().toFixed(2) : '');
        }

        /* ---------- Atualiza resumo e estados ---------- */
        function refresh() {
            syncSinglePayment();

            var count = $items.children('tr').length;
            var t = total();
            var p = paid();
            var diff = round2(t - p);
            var invalid = hasInvalidQty();

            $('#pdv-subtotal').text(money.format(subtotal()));
            $('#pdv-total').text(money.format(t));
            $('#pdv-paid').text(money.format(p));
            $('#pdv-count').text(count + (count === 1 ? ' item' : ' itens'));
            $('#pdv-empty').toggleClass('d-none', count > 0);
            $finalize.prop('disabled', count === 0 || invalid || diff !== 0 || t === 0);

            var state, text;
            if (count === 0) {
                state = 'secondary'; text = 'Adicione produtos para liberar o fechamento.';
            } else if (invalid) {
                state = 'danger'; text = 'Informe quantidade maior que zero em todos os itens.';
            } else if (t === 0) {
                state = 'warning'; text = 'O total está zerado. Revise o desconto.';
            } else if (diff > 0) {
                state = 'warning'; text = 'Faltam ' + money.format(diff) + ' para fechar a venda.';
            } else if (diff < 0) {
                state = 'danger'; text = 'Os pagamentos excedem o total em ' + money.format(-diff) + '.';
            } else {
                state = 'success'; text = 'Pagamento conferido. Pronto para finalizar.';
            }
            $('#pdv-balance').attr('class', 'alert alert-' + state + ' py-2 px-3 small mb-3').text(text);
        }

        /* ---------- Busca ---------- */
        function closeSuggestions() {
            $suggestions.addClass('d-none').empty();
        }

        function renderSuggestions(list) {
            $suggestions.empty().removeClass('d-none');
            if (!list || !list.length) {
                $suggestions.append($('<div class="list-group-item text-secondary">').text('Nenhum produto encontrado.'));
                return;
            }
            list.forEach(function (p) {
                var $btn = $('<button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-3">');
                $btn.append(
                    $('<span class="text-truncate">').text(p.nome)
                        .append($('<small class="d-block text-secondary">').text(p.sku ? 'SKU ' + p.sku : 'Sem SKU')),
                    $('<strong class="text-nowrap">').text(money.format(num(p.preco)))
                );
                $btn.on('click', function () { addProduct(p); });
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
                    AG.showError('Não foi possível buscar produtos. Verifique sua conexão e tente novamente.', null, 'Erro na busca');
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
            if (!$(e.target).closest('#product-search, #suggestions').length) closeSuggestions();
        });

        /* ---------- Carrinho ---------- */
        function addProduct(p) {
            var $existing = $items.children('tr[data-id="' + p.id + '"]');
            if ($existing.length) {
                var $qty = $existing.find('.js-qty');
                $qty.val(round2(num($qty.val()) + 1)).trigger('change');
            } else {
                var price = num(p.preco);
                var $row = $('<tr>').attr({ 'data-id': p.id, 'data-unit': price });
                $row.append(
                    $('<td>').append(
                        $('<div class="fw-semibold">').text(p.nome),
                        $('<input type="hidden" name="produto_id[]">').val(p.id)
                    ),
                    $('<td>').append(
                        $('<input type="number" class="form-control form-control-sm js-qty" name="quantidade[]" min="0.001" step="0.001" value="1" aria-label="Quantidade">')
                    ),
                    $('<td class="text-end text-nowrap">').text(money.format(price)),
                    $('<td class="text-end fw-semibold text-nowrap js-line">').text(money.format(price)),
                    $('<td class="text-end">').append(
                        $('<button type="button" class="btn btn-sm btn-outline-danger js-remove-item" aria-label="Remover item"><i class="bi bi-trash"></i></button>')
                    )
                );
                $items.append($row);
            }
            $search.val('');
            closeSuggestions();
            $search.trigger('focus');
            refresh();
        }

        $items.on('input change', '.js-qty', function () {
            var $row = $(this).closest('tr');
            $row.find('.js-line').text(money.format(lineTotal($row)));
            refresh();
        });

        $items.on('click', '.js-remove-item', function () {
            $(this).closest('tr').remove();
            refresh();
        });

        /* ---------- Pagamentos ---------- */
        var payIndex = 0;

        function addPaymentRow() {
            var rest = round2(total() - paid());
            // Cada linha recebe um índice próprio: radios de linhas diferentes não se misturam.
            var k = payIndex++;
            var holder = document.createElement('div');
            holder.appendChild(document.getElementById('tpl-pay').content.cloneNode(true));
            holder.innerHTML = holder.innerHTML.split('__K__').join(String(k));
            $payments.append($(holder).children());
            if (rest > 0) {
                $payments.children('.js-pay-row').last().find('.js-pay-value').val(rest.toFixed(2));
            }
            refresh();
        }

        $('#add-payment').on('click', addPaymentRow);

        $payments.on('input', '.js-pay-value', function () {
            $(this).data('touched', true);
            refresh();
        });

        $payments.on('change', 'input[type="radio"]', refresh);

        $payments.on('click', '.js-remove-pay', function () {
            if ($payments.children('.js-pay-row').length > 1) {
                $(this).closest('.js-pay-row').remove();
                refresh();
            }
        });

        $desconto.on('input', refresh);

        // Enter em qualquer campo não deve enviar a venda por engano
        $form.on('keydown', 'input', function (e) {
            if (e.key === 'Enter') e.preventDefault();
        });

        /* ---------- Finalização ---------- */
        function resetSale() {
            $form.trigger('pdv:reset');
            $items.empty();
            $payments.empty();
            $desconto.val('0');
            $search.val('');
            closeSuggestions();
            addPaymentRow();
        }

        $form.on('submit', function (e) {
            e.preventDefault();
            if ($form.data('busy')) return;

            if (!$items.children('tr').length) {
                return AG.showError('Adicione ao menos um produto antes de finalizar a venda.', null, 'Venda vazia');
            }
            if (hasInvalidQty()) {
                return AG.showError('Informe uma quantidade maior que zero em todos os itens.', null, 'Quantidade inválida');
            }
            var t = total();
            var p = paid();
            if (round2(t - p) !== 0) {
                return AG.showError(
                    'A soma dos pagamentos (' + money.format(p) + ') precisa ser igual ao total da venda (' + money.format(t) + ').',
                    null, 'Pagamento não confere'
                );
            }

            $form.data('busy', true);
            AG.setBusy($finalize, true);

            $.ajax({
                url: $form.attr('action') || window.location.href,
                method: 'POST',
                data: $form.serialize(),
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
            .done(function (res) {
                AG.toast(res.message + (res.numero ? ' — nº ' + res.numero : '') + (res.cliente ? ' — ' + res.cliente : ''), 'success', 4500);
                if (res.nota) AG.toast(res.nota, 'info', 5000);
                if (res.aviso) AG.toast(res.aviso, 'warning', 7000);
                resetSale();
            })
            .fail(function (xhr, textStatus) {
                var res = xhr.responseJSON || {};
                var msg = (textStatus === 'parsererror' || xhr.status === 401)
                    ? 'Sua sessão pode ter expirado. Atualize a página e faça login novamente.'
                    : (res.message || 'Não foi possível registrar a venda. Tente novamente.');
                AG.showError(msg, res.errors, 'Venda não registrada');
            })
            .always(function () {
                $form.data('busy', false);
                AG.setBusy($finalize, false);
                refresh();
            });
        });

        /* ---------- Início ---------- */
        addPaymentRow();
        refresh();
    });
})(window.jQuery, window.AG);
