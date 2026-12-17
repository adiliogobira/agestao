<?php
declare(strict_types=1);

namespace App\Module\Platform\Controller;

use App\Module\Shared\Http\AjaxResponder;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SUPER_ADMIN')]
final class InvoiceController extends AbstractController
{
    #[Route('/platform/invoices', name: 'platform_invoice_index', methods: ['GET'])]
    public function index(Connection $db, Request $request): Response
    {
        $status = (string) $request->query->get('status', '');
        $allowed = ['', 'OPEN', 'PAID', 'OVERDUE', 'CANCELED'];
        if (!in_array($status, $allowed, true)) $status = '';

        $sql = 'SELECT i.*, b.email_cobranca, b.status_assinatura, e.razao_social, e.nome_fantasia
                FROM platform_invoice i
                LEFT JOIN estabelecimento e ON e.id = i.estabelecimento_id
                LEFT JOIN platform_establishment_billing b ON b.estabelecimento_id = i.estabelecimento_id
                WHERE (:status = "" OR i.status = :status)
                ORDER BY i.vencimento_em DESC, i.id DESC';
        $invoices = $db->fetchAllAssociative($sql, ['status' => $status]);

        $summary = $db->fetchAssociative(
            "SELECT COUNT(*) total,
                SUM(status IN ('OPEN','OVERDUE')) pendentes,
                SUM(status = 'OVERDUE' OR (status = 'OPEN' AND vencimento_em < CURDATE())) inadimplentes,
                COALESCE(SUM(CASE WHEN status = 'PAID' THEN valor ELSE 0 END),0) recebido
             FROM platform_invoice"
        ) ?: [];

        return $this->render('platform/invoice/index.html.twig', [
            'invoices' => $invoices, 'summary' => $summary, 'filterStatus' => $status,
        ]);
    }

    #[Route('/platform/invoices/{id}/confirmar-pagamento', name: 'platform_invoice_confirm_payment', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function confirmPayment(int $id, Request $request, Connection $db): Response
    {
        if (!$this->isCsrfTokenValid('invoice_pay_'.$id, (string) $request->request->get('_token'))) {
            return AjaxResponder::error('Sessão expirada. Atualize a página.', 403);
        }

        $invoice = $db->fetchAssociative('SELECT id, estabelecimento_id, status FROM platform_invoice WHERE id = ?', [$id]);
        if (!$invoice) return AjaxResponder::error('Fatura não encontrada.', 404);
        if ($invoice['status'] === 'PAID') return AjaxResponder::error('Esta fatura já está paga.', 409);
        if ($invoice['status'] === 'CANCELED') return AjaxResponder::error('Não é possível confirmar uma fatura cancelada.', 409);

        // A confirmação manual só deve ser usada depois de conferir o crédito recebido.
        $db->beginTransaction();
        try {
            $db->executeStatement("UPDATE platform_invoice SET status = 'PAID', pago_em = NOW() WHERE id = ?", [$id]);
            $db->executeStatement("UPDATE platform_establishment_billing SET status_assinatura = 'ACTIVE', atualizado_em = NOW() WHERE estabelecimento_id = ?", [$invoice['estabelecimento_id']]);
            $db->executeStatement("UPDATE estabelecimento SET status_acesso = 'ACTIVE' WHERE id = ?", [$invoice['estabelecimento_id']]);
            $db->executeStatement('UPDATE usuario SET ativo = 1 WHERE estabelecimento_id = ?', [$invoice['estabelecimento_id']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->isTransactionActive()) $db->rollBack();
            throw $e;
        }

        return AjaxResponder::success('Pagamento confirmado. O acesso do estabelecimento foi liberado.', [
            'redirect' => $this->generateUrl('platform_invoice_index'),
        ]);
    }

    #[Route('/platform/invoices/{id}/notificar', name: 'platform_invoice_notify', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function notify(int $id, Request $request, Connection $db, MailerInterface $mailer): Response
    {
        if (!$this->isCsrfTokenValid('invoice_notify_'.$id, (string) $request->request->get('_token'))) {
            return AjaxResponder::error('Sessão expirada. Atualize a página.', 403);
        }

        $invoice = $db->fetchAssociative(
            'SELECT i.*, b.email_cobranca, b.status_assinatura
             FROM platform_invoice i
             LEFT JOIN platform_establishment_billing b ON b.estabelecimento_id = i.estabelecimento_id
             WHERE i.id = ?',
            [$id]
        );
        if (!$invoice) return AjaxResponder::error('Fatura não encontrada.', 404);
        $emailTo = (string) ($invoice['email_cobranca'] ?? '');
        if (!filter_var($emailTo, FILTER_VALIDATE_EMAIL)) {
            return AjaxResponder::error('O estabelecimento não possui um e-mail de cobrança válido.', 422);
        }

        $due = (new \DateTimeImmutable($invoice['vencimento_em']))->format('d/m/Y');
        $amount = 'R$ '.number_format((float) $invoice['valor'], 2, ',', '.');
        $subject = 'Lembrete de mensalidade — AG Gestão Comercial';
        $body = sprintf(
            "Olá!\n\nIdentificamos uma mensalidade do AG Gestão Comercial com vencimento em %s, no valor de %s.\n\nPara evitar interrupções no acesso, pedimos que verifique a situação do pagamento e regularize a fatura pelos canais de cobrança disponibilizados pela nossa equipe.\n\nSe o pagamento já foi realizado, desconsidere esta mensagem.\n\nEquipe AG Apps",
            $due, $amount
        );

        try {
            $mailer->send((new Email())->to($emailTo)->subject($subject)->text($body));
            $db->insert('platform_invoice_notification', [
                'invoice_id' => $id,
                'destinatario' => $emailTo,
                'canal' => 'EMAIL',
                'enviado_em' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                'resultado' => 'SENT',
            ]);
        } catch (\Throwable $e) {
            $db->insert('platform_invoice_notification', [
                'invoice_id' => $id,
                'destinatario' => $emailTo,
                'canal' => 'EMAIL',
                'enviado_em' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                'resultado' => 'ERROR',
            ]);
            return AjaxResponder::error('Não foi possível enviar a notificação. Verifique a configuração do MAILER_DSN.', 502);
        }

        return AjaxResponder::success('Notificação enviada para '.$emailTo.'.');
    }
}
