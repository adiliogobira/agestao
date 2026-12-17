<?php
namespace App\Module\Fiscal\Controller;

use App\Module\Fiscal\Entity\FiscalDocument;
use App\Module\Fiscal\Service\DraftXmlProvider;
use App\Module\Sales\Entity\Sale;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class FiscalController extends AbstractController
{
    #[Route('/fiscal/venda/{id}/rascunho', name: 'fiscal_draft', methods: ['POST'])]
    public function draft(Sale $sale, EntityManagerInterface $em, DraftXmlProvider $provider): Response
    {
        if ($sale->getEstabelecimentoId() !== $this->getUser()->getEstabelecimentoId()) throw $this->createNotFoundException();
        $result = $provider->emitir($sale);
        $doc = (new FiscalDocument())->setEstabelecimentoId($this->getUser()->getEstabelecimentoId())
            ->setVendaId($sale->getId())->setModelo('55')->setStatus('RASCUNHO')->setCriadoEm(new \DateTimeImmutable());
        $em->persist($doc); $em->flush();
        return $this->render('fiscal/draft.html.twig', ['result'=>$result, 'document'=>$doc]);
    }
}
