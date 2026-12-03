<?php
namespace App\Module\Product\Controller;

use App\Module\Product\Entity\Product;
use App\Module\Shared\Http\AjaxResponder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/produtos')]
final class ProductController extends AbstractController
{
    private const CSRF_EXPIRADO = 'Sua sessão de formulário expirou. Recarregue a página e tente novamente.';

    private const PRODUCT_FIELDS = [
        ['name' => 'nome',     'label' => 'Nome',                   'type' => 'text',   'required' => true,  'col' => 'col-12'],
        ['name' => 'sku',      'label' => 'SKU',                    'type' => 'text',   'required' => false, 'col' => 'col-12 col-md-6'],
        ['name' => 'ean',      'label' => 'EAN / código de barras', 'type' => 'text',   'required' => false, 'col' => 'col-12 col-md-6'],
        ['name' => 'preco',    'label' => 'Preço base',             'type' => 'number', 'required' => true,  'col' => 'col-12 col-md-6'],
        ['name' => 'custo',    'label' => 'Custo',                  'type' => 'number', 'required' => false, 'col' => 'col-12 col-md-6'],
        ['name' => 'aliquota', 'label' => 'Alíquota padrão (%)',    'type' => 'number', 'required' => false, 'col' => 'col-12 col-md-6'],
        ['name' => 'estoque',  'label' => 'Estoque inicial',        'type' => 'number', 'required' => false, 'col' => 'col-12 col-md-6'],
        ['name' => 'cfop',     'label' => 'CFOP',                   'type' => 'text',   'required' => false, 'col' => 'col-12 col-md-6'],
    ];

    #[Route('', name: 'product_index', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $items = $em->getRepository(Product::class)->findBy(
            ['estabelecimentoId' => $this->getUser()->getEstabelecimentoId()],
            ['nome' => 'ASC']
        );

        return $this->render('product/index.html.twig', ['items' => $items]);
    }

    #[Route('/novo', name: 'product_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $error = null;

        if ($request->isMethod('POST')) {
            $ajax = AjaxResponder::isAjax($request);
            if (!$this->isCsrfTokenValid('product_form', (string) $request->request->get('_token'))) {
                if ($ajax) return AjaxResponder::error(self::CSRF_EXPIRADO, 403);
                throw $this->createAccessDeniedException();
            }

            $p = new Product();
            $p->setEstabelecimentoId($this->getUser()->getEstabelecimentoId())
                ->setNome(trim((string) $request->request->get('nome')))
                ->setSku($request->request->get('sku') ?: null)
                ->setEan($request->request->get('ean') ?: null)
                ->setPreco(str_replace(',', '.', (string) $request->request->get('preco')))
                ->setCusto(str_replace(',', '.', (string) $request->request->get('custo', '0')))
                ->setAliquota(str_replace(',', '.', (string) $request->request->get('aliquota', '0')))
                ->setEstoque(str_replace(',', '.', (string) $request->request->get('estoque', '0')))
                ->setCfop($request->request->get('cfop') ?: null);

            $errors = [];
            if ($p->getNome() === '') {
                $errors['nome'] = 'Informe o nome do produto.';
            }
            if (!is_numeric($p->getPreco()) || (float) $p->getPreco() < 0) {
                $errors['preco'] = 'Informe um preço válido.';
            }

            if ($errors) {
                if ($ajax) return AjaxResponder::error('Revise os campos destacados.', 422, $errors);
                $error = 'Informe nome e preço válido.';
            } else {
                $em->persist($p);
                $em->flush();

                if ($ajax) {
                    return AjaxResponder::success('Produto cadastrado com sucesso.', ['redirect' => $this->generateUrl('product_index')]);
                }
                return $this->redirectToRoute('product_index');
            }
        }

        return $this->render('product/form.html.twig', [
            'fields' => self::PRODUCT_FIELDS,
            'error'  => $error,
        ]);
    }
}
