<?php
declare(strict_types=1);

namespace App\Module\Customer\Controller;

use App\Module\Customer\Repository\CustomerRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[\App\Module\Platform\Billing\Gate\PlanoRecurso('clientes')]
final class CustomerApiController extends AbstractController
{
    #[Route('/api/clientes/busca', name: 'api_customer_search', methods: ['GET'])]
    public function search(Request $request, CustomerRepository $customers): JsonResponse
    {
        $tenant = $this->getUser()->getEstabelecimentoId();
        $term = trim((string) $request->query->get('q', ''));
        if (mb_strlen($term) < 2) {
            return $this->json([]);
        }

        $rows = [];
        foreach ($customers->searchForTenant($tenant, $term) as $c) {
            $endereco = $c->getEnderecoEntrega();
            $rows[] = [
                'id'            => $c->getId(),
                'nome'          => $c->getNome(),
                'cpf'           => $c->getCpfFormatado(),
                'email'         => $c->getEmail(),
                'receber_email' => $c->isReceberEmail(),
                'endereco'      => $endereco?->getLinhaFormatada(),
            ];
        }

        return $this->json($rows);
    }
}
