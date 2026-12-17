<?php
declare(strict_types=1);

namespace App\Module\Lgpd\Controller;

use App\Module\Lgpd\Service\LgpdService;
use App\Module\Security\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/lgpd')]
final class LgpdController extends AbstractController
{
    public function __construct(private readonly LgpdService $lgpd, #[Autowire('%lgpd_dpo_email%')] private readonly string $dpo) {}

    #[Route('', name: 'lgpd_index', methods: ['GET'])]
    public function index(Connection $db): Response
    {
        $tenant = $this->tenant();
        $clientes = $db->fetchAllAssociative(
            'SELECT id, nome, ativo FROM cliente WHERE estabelecimento_id = ? ORDER BY nome LIMIT 50',
            [$tenant]
        );

        return $this->render('lgpd/index.html.twig', [
            'registros' => $this->lgpd->registrosRecentes($tenant),
            'clientes' => $clientes,
            'dpo' => $this->dpo,
            'versao' => $this->lgpd->versao(),
        ]);
    }

    #[Route('/aceitar', name: 'lgpd_aceitar', methods: ['GET', 'POST'])]
    public function aceitar(Request $request): Response
    {
        $usuario = $this->getUser();
        if (!$usuario instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('lgpd_aceitar', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }
            if (!$request->request->getBoolean('concordo')) {
                $this->addFlash('danger', 'Marque a opção para continuar.');

                return $this->redirectToRoute('lgpd_aceitar');
            }
            $this->lgpd->registrarConsentimento($usuario->getId(), $usuario->getEstabelecimentoId());

            return $this->redirectToRoute('app_dashboard');
        }

        return $this->render('lgpd/aceitar.html.twig', ['versao' => $this->lgpd->versao(), 'dpo' => $this->dpo]);
    }

    #[Route('/titular/{id}/exportar', name: 'lgpd_exportar', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportar(int $id): Response
    {
        $tenant = $this->tenant();
        $dados = $this->lgpd->exportarTitular($tenant, $id);
        if ($dados === null) {
            throw $this->createNotFoundException();
        }
        $this->lgpd->registrar($tenant, $this->getUser()->getId(), 'EXPORTACAO', 'cliente', $id);

        return new Response(
            json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            200,
            ['Content-Type' => 'application/json; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="titular-'.$id.'.json"', 'Cache-Control' => 'private, no-store']
        );
    }

    #[Route('/titular/{id}/anonimizar', name: 'lgpd_anonimizar', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function anonimizar(int $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('lgpd_anonimizar_'.$id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->lgpd->anonimizarTitular($this->tenant(), $id, $this->getUser()->getId())) {
            throw $this->createNotFoundException();
        }
        $this->addFlash('success', 'Dados pessoais do cliente removidos. Documentos fiscais autorizados seguem a guarda legal.');

        return $this->redirectToRoute('lgpd_index');
    }

    private function tenant(): int
    {
        return $this->getUser()->getEstabelecimentoId();
    }
}
