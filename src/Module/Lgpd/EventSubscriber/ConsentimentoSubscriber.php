<?php
declare(strict_types=1);

namespace App\Module\Lgpd\EventSubscriber;

use App\Module\Lgpd\Service\LgpdService;
use App\Module\Security\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Usuário logado sem aceite da versão atual da política é levado a aceitá-la antes de usar o painel. */
final class ConsentimentoSubscriber implements EventSubscriberInterface
{
    private const LIVRES = ['lgpd_aceitar', 'app_logout', 'app_login', 'app_home', 'landing_privacidade', 'landing_sobre', 'landing_planos', 'landing_contato'];

    public function __construct(
        private readonly Security $security,
        private readonly LgpdService $lgpd,
        private readonly UrlGeneratorInterface $urls,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 8]];
    }

    public function onRequest(RequestEvent $evento): void
    {
        if (!$evento->isMainRequest()) {
            return;
        }
        $rota = (string) $evento->getRequest()->attributes->get('_route');
        if ($rota === '' || str_starts_with($rota, '_') || in_array($rota, self::LIVRES, true)) {
            return;
        }

        $usuario = $this->security->getUser();
        if (!$usuario instanceof User || $this->lgpd->consentimentoRegistrado($usuario->getId())) {
            return;
        }

        $evento->setResponse(new RedirectResponse($this->urls->generate('lgpd_aceitar')));
    }
}
