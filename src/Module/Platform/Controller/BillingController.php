<?php

declare(strict_types=1);

namespace App\Module\Platform\Controller;

use App\Module\Shared\Http\AjaxResponder;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_SUPER_ADMIN')]
final class BillingController extends AbstractController
{
    #[Route('/platform/faturamento', name: 'platform_billing_index', methods: ['GET'])]
    public function index(Connection $db, Request $request): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $rows = $db->fetchAllAssociative(
            "SELECT e.id, e.razao_social, e.nome_fantasia, e.documento, e.status_acesso,
                    COALESCE(NULLIF(e.nome_fantasia, ''), e.razao_social) AS nome,
                    GROUP_CONCAT(DISTINCT u.email ORDER BY u.email SEPARATOR ', ') AS usuarios
             FROM estabelecimento e
             LEFT JOIN usuario u ON u.estabelecimento_id = e.id
             WHERE (:q = '' OR CAST(e.id AS CHAR) LIKE :like OR e.razao_social LIKE :like
                    OR e.nome_fantasia LIKE :like OR e.documento LIKE :like OR u.email LIKE :like)
             GROUP BY e.id, e.razao_social, e.nome_fantasia, e.documento, e.status_acesso
             ORDER BY e.id DESC",
            ['q' => $q, 'like' => '%'.$q.'%']
        );

        $settings = [];
        if ($rows !== []) {
            $ids = array_map(static fn(array $r): int => (int) $r['id'], $rows);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            foreach ($db->fetchAllAssociative("SELECT * FROM platform_establishment_billing WHERE estabelecimento_id IN ($placeholders)", $ids) as $row) {
                $settings[(int) $row['estabelecimento_id']] = $row;
            }
        }

        return $this->render('platform/billing/index.html.twig', [
            'establishments' => $rows, 'settings' => $settings, 'search' => $q,
        ]);
    }

    #[Route('/platform/faturamento/{id}', name: 'platform_billing_edit', requirements: ['id' => '\\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, Connection $db): Response
    {
        $establishment = $db->fetchAssociative(
            "SELECT e.id, COALESCE(NULLIF(e.nome_fantasia, ''), e.razao_social) AS nome,
                    e.razao_social, e.documento, GROUP_CONCAT(DISTINCT u.email SEPARATOR ', ') AS usuarios
             FROM estabelecimento e LEFT JOIN usuario u ON u.estabelecimento_id = e.id
             WHERE e.id = ? GROUP BY e.id, e.nome_fantasia, e.razao_social, e.documento",
            [$id]
        );
        if (!$establishment) throw $this->createNotFoundException('Estabelecimento não encontrado.');

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('platform_billing_'.$id, (string) $request->request->get('_token'))) {
                return AjaxResponder::error('Sessão expirada. Atualize a página.', 403);
            }
            $plan = trim((string) $request->request->get('plano', ''));
            $amount = str_replace(',', '.', trim((string) $request->request->get('valor_mensal', '')));
            $day = (int) $request->request->get('dia_vencimento', 10);
            $email = trim((string) $request->request->get('email_cobranca', ''));
            $trialEnd = trim((string) $request->request->get('trial_ate', ''));
            $status = (string) $request->request->get('status_assinatura', 'PENDING_PAYMENT');
            $allowed = ['PENDING_PAYMENT', 'TRIAL', 'ACTIVE', 'PAST_DUE', 'SUSPENDED', 'CANCELED'];

            if ($plan === '' || !is_numeric($amount) || (float) $amount < 0 || $day < 1 || $day > 28
                || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($status, $allowed, true)
                || ($trialEnd !== '' && !\DateTimeImmutable::createFromFormat('Y-m-d', $trialEnd))) {
                return AjaxResponder::error('Confira plano, valor, dia de vencimento, e-mail, período de avaliação e situação.', 422);
            }

            $db->executeStatement(
                'INSERT INTO platform_establishment_billing
                    (estabelecimento_id, plano, valor_mensal, dia_vencimento, email_cobranca, trial_ate, status_assinatura, atualizado_em)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE plano=VALUES(plano), valor_mensal=VALUES(valor_mensal),
                    dia_vencimento=VALUES(dia_vencimento), email_cobranca=VALUES(email_cobranca),
                    trial_ate=VALUES(trial_ate), status_assinatura=VALUES(status_assinatura), atualizado_em=NOW()',
                [$id, $plan, $amount, $day, $email, $trialEnd !== '' ? $trialEnd : null, $status]
            );

            return AjaxResponder::success('Configuração de faturamento salva.', [
                'redirect' => $this->generateUrl('platform_billing_index'),
            ]);
        }

        $billing = $db->fetchAssociative('SELECT * FROM platform_establishment_billing WHERE estabelecimento_id = ?', [$id]) ?: [
            'plano' => 'Mensal', 'valor_mensal' => '0.00', 'dia_vencimento' => 10,
            'email_cobranca' => '', 'trial_ate' => null, 'status_assinatura' => 'PENDING_PAYMENT',
        ];

        return $this->render('platform/billing/edit.html.twig', [
            'establishment' => $establishment, 'billing' => $billing,
        ]);
    }
}
