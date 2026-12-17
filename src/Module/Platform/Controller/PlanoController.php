<?php
declare(strict_types=1);

namespace App\Module\Platform\Controller;

use App\Module\Platform\Billing\PlanoService;
use App\Module\Platform\Billing\RecursoPlano;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Planos da plataforma: cadastro, edição, desativação e comparação de recursos. */
#[IsGranted('ROLE_SUPER_ADMIN')]
final class PlanoController extends AbstractController
{
    public function __construct(private readonly PlanoService $planos) {}

    #[Route('/platform/planos', name: 'platform_planos_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('platform/planos/index.html.twig', [
            'planos' => $this->planos->todosComRecursos(),
            'grupos' => RecursoPlano::GRUPOS,
        ]);
    }

    #[Route('/platform/planos/novo', name: 'platform_planos_new', methods: ['GET', 'POST'])]
    public function novo(Request $request): Response
    {
        return $this->formulario($request, null);
    }

    #[Route('/platform/planos/{id}/editar', name: 'platform_planos_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function editar(int $id, Request $request): Response
    {
        $plano = $this->planos->obter($id);
        if ($plano === null) {
            throw $this->createNotFoundException('Plano não encontrado.');
        }

        return $this->formulario($request, $plano);
    }

    #[Route('/platform/planos/{id}/status', name: 'platform_planos_status', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function status(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('platform_plano_status_'.$id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if ($this->planos->obter($id) === null) {
            throw $this->createNotFoundException('Plano não encontrado.');
        }

        $ativo = $this->planos->alternarAtivo($id);
        $this->addFlash('success', $ativo
            ? 'Plano ativado. Ele volta a aparecer na landing e pode ser escolhido.'
            : 'Plano desativado. Ele some da landing e não pode ser escolhido. Assinaturas já existentes continuam até o fim do período.');

        return $this->redirectToRoute('platform_planos_index');
    }

    /** @param array<string, mixed>|null $plano */
    private function formulario(Request $request, ?array $plano): Response
    {
        $id = $plano['id'] ?? null;
        $erros = [];
        $valores = $plano ? $this->valoresDe($plano) : $this->valoresPadrao();

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('platform_plano_'.($id ?? 'novo'), (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }

            $valores = $this->lerEntrada($request);
            $erros = $this->planos->validar($valores, $id);

            if ($erros === []) {
                $this->planos->salvar($id, $valores);
                $this->addFlash('success', $id === null ? 'Plano cadastrado.' : 'Plano atualizado.');

                return $this->redirectToRoute('platform_planos_index');
            }
            $this->addFlash('danger', 'Revise os campos destacados.');
        }

        return $this->render('platform/planos/form.html.twig', [
            'plano' => $plano,
            'valores' => $valores,
            'erros' => $erros,
            'grupos' => RecursoPlano::GRUPOS,
        ], new Response('', $erros === [] || $request->isMethod('GET') ? 200 : 422));
    }

    /** @return array<string, mixed> */
    private function lerEntrada(Request $request): array
    {
        $r = $request->request;

        return [
            'nome' => trim((string) $r->get('nome', '')),
            'descricao' => trim((string) $r->get('descricao', '')),
            'valor' => str_replace(',', '.', trim((string) $r->get('valor', ''))),
            'ordem' => (int) $r->get('ordem', 0),
            'limite' => trim((string) $r->get('limite', '')),
            'destaque' => $r->getBoolean('destaque'),
            'ativo' => $r->getBoolean('ativo'),
            'recursos' => array_values(array_intersect((array) $r->all('recursos'), RecursoPlano::codigos())),
        ];
    }

    /** @param array<string, mixed> $plano */
    private function valoresDe(array $plano): array
    {
        return [
            'nome' => (string) $plano['nome'],
            'descricao' => (string) ($plano['descricao'] ?? ''),
            'valor' => number_format((float) $plano['valor_mensal'], 2, '.', ''),
            'ordem' => (int) $plano['ordem'],
            'limite' => $plano['limite_usuarios'] !== null ? (string) $plano['limite_usuarios'] : '',
            'destaque' => (bool) $plano['destaque'],
            'ativo' => (bool) $plano['ativo'],
            'recursos' => $plano['recursos'],
        ];
    }

    /** @return array<string, mixed> */
    private function valoresPadrao(): array
    {
        return ['nome' => '', 'descricao' => '', 'valor' => '', 'ordem' => 0, 'limite' => '', 'destaque' => false, 'ativo' => true, 'recursos' => []];
    }
}
