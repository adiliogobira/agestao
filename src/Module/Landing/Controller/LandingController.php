<?php
declare(strict_types=1);

namespace App\Module\Landing\Controller;

use App\Module\Platform\Billing\BillingService;
use App\Module\Platform\Billing\PlanoService;
use App\Module\Platform\Billing\RecursoPlano;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Site público: início, sobre, planos, contato e privacidade. */
final class LandingController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(BillingService $billing): Response
    {
        return $this->render('landing/index.html.twig', ['planos' => $billing->planos()]);
    }

    #[Route('/sobre', name: 'landing_sobre', methods: ['GET'])]
    public function sobre(): Response
    {
        return $this->render('landing/sobre.html.twig');
    }

    #[Route('/planos', name: 'landing_planos', methods: ['GET'])]
    public function planos(PlanoService $planos): Response
    {
        return $this->render('landing/planos.html.twig', [
            'planos' => $planos->ativosComRecursos(),
            'grupos' => RecursoPlano::GRUPOS,
        ]);
    }

    #[Route('/privacidade', name: 'landing_privacidade', methods: ['GET'])]
    public function privacidade(#[Autowire('%lgpd_dpo_email%')] string $dpo, #[Autowire('%lgpd_versao%')] string $versao): Response
    {
        return $this->render('landing/privacidade.html.twig', ['dpo' => $dpo, 'versao' => $versao]);
    }

    #[Route('/contato', name: 'landing_contato', methods: ['GET', 'POST'])]
    public function contato(Request $request, Connection $db): Response
    {
        $valores = ['nome' => '', 'email' => '', 'telefone' => '', 'mensagem' => ''];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('contato_form', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $valores = [
                'nome' => trim((string) $request->request->get('nome', '')),
                'email' => trim((string) $request->request->get('email', '')),
                'telefone' => preg_replace('/\D+/', '', (string) $request->request->get('telefone', '')) ?? '',
                'mensagem' => trim((string) $request->request->get('mensagem', '')),
            ];
            $consentimento = $request->request->getBoolean('consentimento');

            if ($valores['nome'] === '' || mb_strlen($valores['nome']) > 120) {
                $this->addFlash('danger', 'Informe seu nome.');
            } elseif (filter_var($valores['email'], FILTER_VALIDATE_EMAIL) === false) {
                $this->addFlash('danger', 'Informe um e-mail válido.');
            } elseif (mb_strlen($valores['mensagem']) < 10) {
                $this->addFlash('danger', 'Escreva uma mensagem com pelo menos 10 caracteres.');
            } elseif (!$consentimento) {
                $this->addFlash('danger', 'Para enviar, confirme que concorda com o uso dos seus dados para o contato (LGPD).');
            } else {
                $db->insert('contato_mensagem', [
                    'nome' => mb_substr($valores['nome'], 0, 120),
                    'email' => mb_substr($valores['email'], 0, 180),
                    'telefone' => $valores['telefone'] !== '' ? $valores['telefone'] : null,
                    'mensagem' => $valores['mensagem'],
                    'consentimento' => 1,
                    'criado_em' => date('Y-m-d H:i:s'),
                ]);
                $this->addFlash('success', 'Mensagem enviada. Retornaremos pelo e-mail informado.');

                return $this->redirectToRoute('landing_contato');
            }
        }

        return $this->render('landing/contato.html.twig', ['valores' => $valores]);
    }
}
