<?php
declare(strict_types=1);

namespace App\Module\Platform\Billing\Gate;

use App\Module\Platform\Billing\RecursoPlano;
use App\Module\Security\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Bloqueia a rota quando o plano do estabelecimento não inclui um dos recursos exigidos. */
final class PlanoRecursoSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly PlanoGate $gate,
        private readonly UrlGeneratorInterface $urls,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => ['onController', -10]];
    }

    public function onController(ControllerEvent $evento): void
    {
        $controller = $evento->getController();
        if (is_array($controller)) {
            $classe = new \ReflectionClass($controller[0]);
            $metodo = new \ReflectionMethod($controller[0], $controller[1]);
        } elseif (is_object($controller)) {
            $classe = new \ReflectionClass($controller);
            $metodo = new \ReflectionMethod($controller, '__invoke');
        } else {
            return;
        }

        $exigidos = [];
        foreach ([$classe, $metodo] as $ref) {
            foreach ($ref->getAttributes(PlanoRecurso::class) as $atributo) {
                $exigidos[] = $atributo->newInstance()->codigo;
            }
        }
        if ($exigidos === []) {
            return;
        }

        $usuario = $this->security->getUser();
        if (!$usuario instanceof User) {
            return;
        }
        $tenant = $usuario->getEstabelecimentoId();

        $faltando = array_values(array_filter($exigidos, fn (string $c): bool => !$this->gate->permite($tenant, $c)));
        if ($faltando === []) {
            return;
        }

        $mensagem = sprintf('Seu plano atual não inclui "%s". Fale com o administrador para conhecer os planos disponíveis.', RecursoPlano::rotulo($faltando[0]));
        $requisicao = $evento->getRequest();

        if (str_starts_with((string) $requisicao->attributes->get('_route'), 'api_') || $requisicao->isXmlHttpRequest()) {
            $evento->setController(static fn (): JsonResponse => new JsonResponse(['erro' => $mensagem], 403));

            return;
        }

        $requisicao->getSession()->getFlashBag()->add('warning', $mensagem);
        $destino = $this->urls->generate('app_dashboard');
        $evento->setController(static fn (): RedirectResponse => new RedirectResponse($destino));
    }
}
