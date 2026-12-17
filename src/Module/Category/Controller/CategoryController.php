<?php
namespace App\Module\Category\Controller;

use App\Module\Category\Entity\Category;
use App\Module\Shared\Http\AjaxResponder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/categorias')]
#[\App\Module\Platform\Billing\Gate\PlanoRecurso('categorias')]
final class CategoryController extends AbstractController
{
    private const CSRF_EXPIRADO = 'Sua sessão de formulário expirou. Recarregue a página e tente novamente.';

    #[Route('', name: 'category_index', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $items = $em->getRepository(Category::class)->findBy(['estabelecimentoId' => $this->getUser()->getEstabelecimentoId()], ['nome' => 'ASC']);
        return $this->render('category/index.html.twig', ['items' => $items]);
    }

    #[Route('/nova', name: 'category_new', methods: ['GET','POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $item = new Category();
        if (!$request->isMethod('POST')) {
            return $this->render('category/form.html.twig', ['item' => $item]);
        }

        $ajax = AjaxResponder::isAjax($request);
        if (!$this->isCsrfTokenValid('category_form', (string) $request->request->get('_token'))) {
            if ($ajax) return AjaxResponder::error(self::CSRF_EXPIRADO, 403);
            throw $this->createAccessDeniedException();
        }

        $item->setNome(trim((string) $request->request->get('nome')))
            ->setAtivo(true)
            ->setEstabelecimentoId($this->getUser()->getEstabelecimentoId());

        if ($item->getNome() === '') {
            if ($ajax) return AjaxResponder::error('Informe o nome da categoria.', 422, ['nome' => 'Campo obrigatório.']);
            return $this->render('category/form.html.twig', ['item' => $item, 'error' => 'Informe o nome.']);
        }

        $em->persist($item);
        $em->flush();

        if ($ajax) {
            return AjaxResponder::success('Categoria cadastrada com sucesso.', ['redirect' => $this->generateUrl('category_index')]);
        }
        return $this->redirectToRoute('category_index');
    }

    #[Route('/{id}/status', name: 'category_status', methods: ['POST'])]
    public function status(Category $item, Request $request, EntityManagerInterface $em): Response
    {
        $ajax = AjaxResponder::isAjax($request);
        if ($item->getEstabelecimentoId() !== $this->getUser()->getEstabelecimentoId()) throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('category_'.$item->getId(), (string) $request->request->get('_token'))) {
            if ($ajax) return AjaxResponder::error(self::CSRF_EXPIRADO, 403);
            throw $this->createAccessDeniedException();
        }

        $item->setAtivo(!$item->isAtivo());
        $em->flush();

        if ($ajax) {
            return AjaxResponder::success(
                $item->isAtivo() ? 'Categoria ativada.' : 'Categoria desativada.',
                ['ativo' => $item->isAtivo()]
            );
        }
        return $this->redirectToRoute('category_index');
    }
}
