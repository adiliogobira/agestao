<?php
declare(strict_types=1);

namespace App\Module\Fiscal\Controller;

use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Fiscal\Certificado\CertificateVault;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Certificado A1 e credenciais CSC do estabelecimento. Só administradores. */
#[IsGranted('ROLE_ADMIN')]
#[Route('/configuracoes/certificado')]
final class CertificadoController extends AbstractController
{
    private const TAMANHO_MAXIMO = 2 * 1024 * 1024;

    #[Route('', name: 'certificado_index', methods: ['GET'])]
    public function index(CertificateVault $vault, EntityManagerInterface $em): Response
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        $certificado = $vault->status($tenant);
        $emitente = $em->find(EstablishmentSetting::class, $tenant);

        return $this->render('settings/certificado.html.twig', [
            'certificado' => $certificado,
            'diasRestantes' => $certificado ? $this->diasAte($certificado->getValidoAte()) : null,
            'cscId' => $emitente?->getCscId(),
            'temCsc' => $emitente?->getCscCifrado() !== null,
            'cnpjEmitente' => $emitente?->getCnpj(),
        ]);
    }

    #[Route('/upload', name: 'certificado_upload', methods: ['POST'])]
    public function upload(Request $request, CertificateVault $vault, EntityManagerInterface $em): Response
    {
        $this->validarCsrf('certificado_upload', $request);
        $tenant = $this->getUser()->getEstabelecimentoId();

        $arquivo = $request->files->get('arquivo');
        $senha = (string) $request->request->get('senha', '');
        if ($arquivo === null || !$arquivo->isValid()) {
            return $this->falhou('Envie o arquivo do certificado (.pfx ou .p12).');
        }
        if (!in_array(strtolower((string) $arquivo->getClientOriginalExtension()), ['pfx', 'p12'], true)) {
            return $this->falhou('O arquivo deve ser .pfx ou .p12.');
        }
        if ($arquivo->getSize() > self::TAMANHO_MAXIMO) {
            return $this->falhou('Arquivo grande demais para um certificado A1.');
        }
        if ($senha === '') {
            return $this->falhou('Informe a senha do certificado.');
        }

        $conteudo = (string) file_get_contents($arquivo->getPathname());
        $emitente = $em->find(EstablishmentSetting::class, $tenant);

        try {
            $vault->guardar($tenant, $conteudo, $senha, $this->getUser()->getId(), $emitente?->getCnpj());
            $this->addFlash('success', 'Certificado guardado com segurança. O conteúdo fica cifrado e não pode ser baixado.');
        } catch (\DomainException $e) {
            $this->addFlash('danger', $e->getMessage());
        } finally {
            unset($conteudo, $senha);
        }

        return $this->redirectToRoute('certificado_index');
    }

    #[Route('/remover', name: 'certificado_remover', methods: ['POST'])]
    public function remover(Request $request, CertificateVault $vault): Response
    {
        $this->validarCsrf('certificado_remover', $request);
        $vault->remover($this->getUser()->getEstabelecimentoId());
        $this->addFlash('success', 'Certificado removido. Não será mais possível emitir notas até cadastrar outro.');

        return $this->redirectToRoute('certificado_index');
    }

    #[Route('/csc', name: 'certificado_csc', methods: ['POST'])]
    public function csc(Request $request, CertificateVault $vault): Response
    {
        $this->validarCsrf('certificado_csc', $request);
        $id = trim((string) $request->request->get('csc_id', ''));
        $token = trim((string) $request->request->get('csc_token', ''));

        if (!preg_match('/^\d{1,6}$/', $id)) {
            return $this->falhou('O ID do CSC deve ter de 1 a 6 dígitos.');
        }
        if (mb_strlen($token) < 10 || mb_strlen($token) > 100) {
            return $this->falhou('Informe o código CSC (entre 10 e 100 caracteres).');
        }

        $vault->guardarCsc($this->getUser()->getEstabelecimentoId(), $id, $token);
        $this->addFlash('success', 'CSC guardado com segurança. Necessário para o QR Code da NFC-e.');

        return $this->redirectToRoute('certificado_index');
    }

    private function diasAte(\DateTimeImmutable $data): int
    {
        $diferenca = (new \DateTimeImmutable('today'))->diff($data);

        return $diferenca->invert ? -$diferenca->days : $diferenca->days;
    }

    private function validarCsrf(string $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function falhou(string $mensagem): Response
    {
        $this->addFlash('danger', $mensagem);

        return $this->redirectToRoute('certificado_index');
    }
}
