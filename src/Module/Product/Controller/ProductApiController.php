<?php
namespace App\Module\Product\Controller;

use App\Module\Product\Repository\ProductRepository;
use App\Module\Product\Service\PriceCalculator;
use App\Module\Establishment\Entity\EstablishmentSetting;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[\App\Module\Platform\Billing\Gate\PlanoRecurso('produtos')]
final class ProductApiController extends AbstractController
{
    #[Route('/api/produtos/busca', name: 'api_product_search', methods: ['GET'])]
    public function search(Request $request, ProductRepository $products, PriceCalculator $calculator, EntityManagerInterface $em): JsonResponse
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        $term = trim((string) $request->query->get('q', ''));
        if (mb_strlen($term) < 2) return $this->json([]);
        $setting = $em->find(EstablishmentSetting::class, $tenant);
        $rows = [];
        foreach ($products->searchForTenant($tenant, $term) as $p) {
            $rows[] = ['id' => $p->getId(), 'nome' => $p->getNome(), 'sku' => $p->getSku(),
                'preco' => $calculator->calculate($p, $setting?->getAliquotaGlobal())];
        }
        return $this->json($rows);
    }
}
