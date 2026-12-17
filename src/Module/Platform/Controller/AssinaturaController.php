<?php
declare(strict_types=1);

namespace App\Module\Platform\Controller;

use App\Module\Platform\Billing\BillingService;
use App\Module\Platform\Billing\PeriodoAssinatura;
use App\Module\Security\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Minha assinatura: plano atual, cartão recorrente (checkout transparente) e PIX mensal.
 * Acessível pelo login normal ou pela renovação (/renovar), que guarda o estabelecimento na sessão.
 */
final class AssinaturaController extends AbstractController
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly Connection $db,
        #[Autowire('%mercadopago_public_key%')] private readonly string $chavePublica,
    ) {}

    #[Route('/assinatura', name: 'assinatura_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $contexto = $this->contexto($request);
        if ($contexto instanceof RedirectResponse) {
            return $contexto;
        }
        [$tenant, $email] = $contexto;

        $estado = $this->billing->estado($tenant);
        $faturas = $this->db->fetchAllAssociative(
            'SELECT id, referencia, valor, vencimento_em, status, pago_em FROM platform_invoice WHERE estabelecimento_id = ? ORDER BY id DESC LIMIT 12',
            [$tenant]
        );

        return $this->render('assinatura/index.html.twig', [
            'estado' => $estado,
            'planos' => $this->billing->planos(),
            'faturas' => $faturas,
            'acesso' => $this->billing->statusAcesso($tenant),
            'diasRestantes' => PeriodoAssinatura::diasRestantes($estado['periodo_ate'] ?? null, new \DateTimeImmutable('today')),
            'email' => $email,
        ]);
    }

    #[Route('/assinatura/plano', name: 'assinatura_plano', methods: ['POST'])]
    public function plano(Request $request): Response
    {
        $contexto = $this->contexto($request);
        if ($contexto instanceof RedirectResponse) {
            return $contexto;
        }
        [$tenant, $email] = $contexto;
        $this->validarCsrf('assinatura_plano', $request);

        try {
            $this->billing->escolherPlano($tenant, $request->request->getInt('plano_id'), $email);
            $this->addFlash('success', 'Plano escolhido. Agora escolha a forma de pagamento.');
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('assinatura_index');
    }

    #[Route('/assinatura/cartao', name: 'assinatura_cartao', methods: ['GET'])]
    public function cartao(Request $request): Response
    {
        $contexto = $this->contexto($request);
        if ($contexto instanceof RedirectResponse) {
            return $contexto;
        }
        [$tenant, $email] = $contexto;

        $estado = $this->billing->estado($tenant);
        if ($estado === null || $estado['plano_id'] === null) {
            $this->addFlash('warning', 'Escolha um plano antes de assinar com cartão.');

            return $this->redirectToRoute('assinatura_index');
        }

        return $this->render('assinatura/cartao.html.twig', [
            'estado' => $estado,
            'email' => $email,
            'chavePublica' => $this->chavePublica,
            'valor' => (float) $estado['plano_valor'],
        ]);
    }

    /** Recebe o token gerado pelo checkout transparente no navegador e cria a assinatura recorrente. */
    #[Route('/assinatura/cartao/criar', name: 'assinatura_cartao_criar', methods: ['POST'])]
    public function criarCartao(Request $request): JsonResponse
    {
        $contexto = $this->contexto($request);
        if ($contexto instanceof RedirectResponse) {
            return $this->json(['erro' => 'Sessão expirada. Faça a renovação novamente.'], 401);
        }
        [$tenant, $emailSessao] = $contexto;
        if (!$this->isCsrfTokenValid('assinatura_cartao', (string) $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['erro' => 'Sessão expirada. Recarregue a página.'], 403);
        }

        $dados = json_decode((string) $request->getContent(), true) ?: [];
        $token = (string) ($dados['token'] ?? '');
        $email = (string) ($dados['email'] ?? $emailSessao);
        if ($token === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->json(['erro' => 'Dados do cartão ou e-mail inválidos.'], 422);
        }

        try {
            $resposta = $this->billing->iniciarCartao($tenant, $token, $email);

            return $this->json(['ok' => true, 'status' => $resposta['status'] ?? null, 'redirect' => $this->generateUrl('assinatura_index')]);
        } catch (\DomainException|\RuntimeException $e) {
            return $this->json(['erro' => $e->getMessage()], 422);
        }
    }

    #[Route('/assinatura/cartao/cancelar', name: 'assinatura_cartao_cancelar', methods: ['POST'])]
    public function cancelarCartao(Request $request): Response
    {
        $contexto = $this->contexto($request);
        if ($contexto instanceof RedirectResponse) {
            return $contexto;
        }
        [$tenant] = $contexto;
        $this->validarCsrf('assinatura_cancelar', $request);

        try {
            $this->billing->cancelarCartao($tenant);
            $this->addFlash('success', 'Recorrência cancelada. O acesso segue até o fim do período já pago.');
        } catch (\Throwable $e) {
            $this->addFlash('danger', 'Não foi possível cancelar agora: '.$e->getMessage());
        }

        return $this->redirectToRoute('assinatura_index');
    }

    #[Route('/assinatura/pix', name: 'assinatura_pix', methods: ['POST'])]
    public function criarPix(Request $request): Response
    {
        $contexto = $this->contexto($request);
        if ($contexto instanceof RedirectResponse) {
            return $contexto;
        }
        [$tenant, $email] = $contexto;
        $this->validarCsrf('assinatura_pix', $request);

        try {
            $resultado = $this->billing->criarFaturaPix($tenant, $email);

            return $this->redirectToRoute('assinatura_pix_ver', ['id' => $resultado['fatura']]);
        } catch (\Throwable $e) {
            $this->addFlash('danger', 'Não foi possível gerar o PIX agora: '.$e->getMessage());

            return $this->redirectToRoute('assinatura_index');
        }
    }

    #[Route('/assinatura/pix/{id}', name: 'assinatura_pix_ver', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function verPix(int $id, Request $request): Response
    {
        $contexto = $this->contexto($request);
        if ($contexto instanceof RedirectResponse) {
            return $contexto;
        }
        [$tenant] = $contexto;

        try {
            $consulta = $this->billing->consultarFatura($tenant, $id);
        } catch (\Throwable $e) {
            $this->addFlash('danger', 'Não foi possível carregar o PIX: '.$e->getMessage());

            return $this->redirectToRoute('assinatura_index');
        }
        if (($consulta['fatura']['status'] ?? '') === 'PAID') {
            $this->addFlash('success', 'Pagamento confirmado. Obrigado!');

            return $this->redirectToRoute('assinatura_index');
        }

        $transacao = $consulta['pagamento']['point_of_interaction']['transaction_data'] ?? [];

        return $this->render('assinatura/pix.html.twig', [
            'fatura' => $consulta['fatura'],
            'qrBase64' => $transacao['qr_code_base64'] ?? null,
            'copiaECola' => $transacao['qr_code'] ?? null,
        ]);
    }

    #[Route('/assinatura/pix/{id}/status', name: 'assinatura_pix_status', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function statusPix(int $id, Request $request): JsonResponse
    {
        $contexto = $this->contexto($request);
        if ($contexto instanceof RedirectResponse) {
            return $this->json(['erro' => 'sessão expirada'], 401);
        }
        [$tenant] = $contexto;

        try {
            $consulta = $this->billing->consultarFatura($tenant, $id);
        } catch (\Throwable $e) {
            return $this->json(['erro' => $e->getMessage()], 422);
        }
        $pago = ($consulta['fatura']['status'] ?? '') === 'PAID';

        return $this->json(['pago' => $pago, 'redirect' => $pago ? $this->generateUrl('assinatura_index') : null]);
    }

    /**
     * Tenant e e-mail da operação: usuário logado, ou o estabelecimento comprovado na renovação.
     *
     * @return array{0: int, 1: string}|RedirectResponse
     */
    private function contexto(Request $request): array|RedirectResponse
    {
        $usuario = $this->getUser();
        if ($usuario instanceof User) {
            return [$usuario->getEstabelecimentoId(), $usuario->getUserIdentifier()];
        }

        $sessao = $request->getSession();
        $tenant = $sessao->get('assinatura_tenant');
        if (is_int($tenant)) {
            return [$tenant, (string) $sessao->get('assinatura_email', '')];
        }

        $this->addFlash('warning', 'Informe seu e-mail e senha para acessar a renovação.');

        return $this->redirectToRoute('renovar_index');
    }

    private function validarCsrf(string $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
