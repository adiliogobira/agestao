<?php

declare(strict_types=1);

namespace App\Module\Platform\Command;

use App\Module\Platform\Entity\PlatformUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:platform:create-admin',
    description: 'Cria um usuário SUPER_ADMIN da plataforma.'
)]
class CreatePlatformAdminCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $io->ask('E-mail do administrador')));
        $nome = trim((string) $io->ask('Nome do administrador'));
        $senha = (string) $io->askHidden('Senha do administrador');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Informe um endereço de e-mail válido.');
            return Command::FAILURE;
        }
        if ($nome === '' || strlen($senha) < 12) {
            $io->error('Nome obrigatório. A senha deve ter pelo menos 12 caracteres.');
            return Command::FAILURE;
        }

        $repository = $this->entityManager->getRepository(PlatformUser::class);
        if ($repository->findOneBy(['email' => $email])) {
            $io->error('Já existe um administrador com esse e-mail.');
            return Command::FAILURE;
        }

        $admin = new PlatformUser($email, $nome);
        $admin->setPassword($this->passwordHasher->hashPassword($admin, $senha));
        $admin->setRoles(['ROLE_SUPER_ADMIN']);

        $this->entityManager->persist($admin);
        $this->entityManager->flush();

        $io->success(sprintf('SUPER_ADMIN %s criado com sucesso.', $email));
        return Command::SUCCESS;
    }
}
