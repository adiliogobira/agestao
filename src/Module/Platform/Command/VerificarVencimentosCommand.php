<?php
declare(strict_types=1);

namespace App\Module\Platform\Command;

use App\Module\Platform\Billing\BillingService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Rode diariamente (cron): suspende acessos vencidos além da tolerância. */
#[AsCommand(name: 'app:billing:verificar', description: 'Suspende acessos com assinatura vencida além da tolerância e marca faturas vencidas.')]
final class VerificarVencimentosCommand extends Command
{
    public function __construct(private readonly BillingService $billing)
    {
        parent::__construct();
    }

    protected function execute(\Symfony\Component\Console\Input\InputInterface $input, \Symfony\Component\Console\Output\OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $r = $this->billing->verificarVencimentos();
        $io->success(sprintf('Suspensos: %d · Em atraso (tolerância): %d · Faturas vencidas: %d', $r['suspensos'], $r['atrasados'], $r['faturas']));

        return Command::SUCCESS;
    }
}
