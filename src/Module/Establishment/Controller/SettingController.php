<?php
namespace App\Module\Establishment\Controller;

use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Shared\Http\AjaxResponder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class SettingController extends AbstractController
{
    #[Route('/configuracoes', name: 'settings_edit', methods: ['GET','POST'])]
    public function edit(Request $request, EntityManagerInterface $em): Response
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        $setting = $em->find(EstablishmentSetting::class, $tenant) ?? (new EstablishmentSetting())->setEstabelecimentoId($tenant);

        if ($request->isMethod('POST')) {
            $ajax = AjaxResponder::isAjax($request);
            if (!$this->isCsrfTokenValid('settings_form', (string) $request->request->get('_token'))) {
                if ($ajax) return AjaxResponder::error('Sua sessão de formulário expirou. Recarregue a página e tente novamente.', 403);
                throw $this->createAccessDeniedException();
            }

            $rate = trim((string) $request->request->get('aliquota_global', ''));
            if ($rate !== '' && (!is_numeric(str_replace(',', '.', $rate)) || (float) str_replace(',', '.', $rate) < 0 || (float) str_replace(',', '.', $rate) > 100)) {
                $mensagem = 'Alíquota deve estar entre 0 e 100%.';
                if ($ajax) return AjaxResponder::error($mensagem, 422, ['aliquota_global' => $mensagem]);
                return $this->render('settings/edit.html.twig', ['setting' => $setting, 'error' => $mensagem]);
            }

            $setting->setAliquotaGlobal($rate === '' ? null : str_replace(',', '.', $rate));
            $setting->setCnpj($request->request->get('cnpj') ?: null);
            $setting->setRazaoSocial($request->request->get('razao_social') ?: null);
            $setting->setEmailContabilidade($request->request->get('email_contabilidade') ?: null);
            $em->persist($setting);
            $em->flush();

            if ($ajax) return AjaxResponder::success('Configurações salvas com sucesso.');

            $this->addFlash('success', 'Configurações salvas.');
            return $this->redirectToRoute('settings_edit');
        }

        return $this->render('settings/edit.html.twig', ['setting' => $setting]);
    }
}
