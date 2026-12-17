<?php

declare(strict_types=1);

namespace App\Module\Registration\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

final class RegistrationController extends AbstractController
{
    #[Route('/cadastro', name: 'establishment_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        Connection $db,
        UserPasswordHasherInterface $passwordHasher,
        MailerInterface $mailer,
        ParameterBagInterface $parameters
    ): Response {
        $monthlyPrice = (float) $parameters->get('platform_monthly_price');
        $paymentInstructions = (string) $parameters->get('platform_payment_instructions');
        $mailerFrom = (string) $parameters->get('platform_mailer_from');
        $errors = [];
        $data = $request->isMethod('POST') ? $request->request->all() : [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('establishment_register', (string) $request->request->get('_token'))) {
                $errors['geral'] = 'Sua sessão expirou. Atualize a página e tente novamente.';
            }

            $documento = preg_replace('/\D+/', '', (string) ($data['documento'] ?? ''));
            $email = mb_strtolower(trim((string) ($data['email_usuario'] ?? '')));
            $emailEstabelecimento = mb_strtolower(trim((string) ($data['email_estabelecimento'] ?? '')));
            $senha = (string) ($data['senha'] ?? '');
            $nomeUsuario = trim((string) ($data['nome_usuario'] ?? ''));
            $razaoSocial = trim((string) ($data['razao_social'] ?? ''));
            $telefone = trim((string) ($data['telefone'] ?? ''));
            $uf = strtoupper(trim((string) ($data['uf'] ?? '')));

            if ($monthlyPrice <= 0) {
                $errors['geral'] = 'O cadastro está temporariamente indisponível. A administração precisa configurar o valor mensal em PLATFORM_MONTHLY_PRICE.';
            }
            // if (!$this->isValidCnpj($documento)) $errors['documento'] = 'Informe um CNPJ válido.';
            if ($razaoSocial === '') $errors['razao_social'] = 'Informe a razão social.';
            if ($nomeUsuario === '') $errors['nome_usuario'] = 'Informe o nome do responsável.';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email_usuario'] = 'Informe um e-mail válido para o usuário.';
            if (!filter_var($emailEstabelecimento, FILTER_VALIDATE_EMAIL)) $errors['email_estabelecimento'] = 'Informe um e-mail válido para o estabelecimento.';
            if (strlen($senha) < 12) $errors['senha'] = 'A senha deve possuir pelo menos 12 caracteres.';
            if ($telefone === '') $errors['telefone'] = 'Informe um telefone de contato.';
            if (strlen($uf) !== 2) $errors['uf'] = 'Informe a UF.';
            if (empty($data['aceite'])) $errors['aceite'] = 'É necessário aceitar os termos para continuar.';

            if (!$errors) {
                if ($db->fetchOne('SELECT id FROM usuario WHERE email = ?', [$email])) {
                    $errors['email_usuario'] = 'Este e-mail já possui cadastro.';
                }
                if ($db->fetchOne('SELECT id FROM estabelecimento WHERE documento = ?', [$documento])) {
                    $errors['documento'] = 'Este CNPJ já possui cadastro.';
                }
            }

            if (!$errors) {
                $db->beginTransaction();
                try {
                    $db->insert('estabelecimento', [
                        'tipo_pessoa' => 'PJ',
                        'documento' => $documento,
                        'razao_social' => $razaoSocial,
                        'nome_fantasia' => trim((string) ($data['nome_fantasia'] ?? '')) ?: null,
                        'telefone' => $telefone,
                        'email' => $emailEstabelecimento,
                        'cep' => trim((string) ($data['cep'] ?? '')),
                        'logradouro' => trim((string) ($data['logradouro'] ?? '')),
                        'numero' => trim((string) ($data['numero'] ?? '')),
                        'complemento' => trim((string) ($data['complemento'] ?? '')) ?: null,
                        'bairro' => trim((string) ($data['bairro'] ?? '')),
                        'cidade' => trim((string) ($data['cidade'] ?? '')),
                        'uf' => $uf,
                        'status_acesso' => 'PENDING_PAYMENT',
                        'criado_em' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                    ]);
                    $establishmentId = (int) $db->lastInsertId();

                    $hashedPassword = $passwordHasher->hashPassword(
                        new \App\Module\Security\Entity\User($email, $nomeUsuario, $establishmentId),
                        $senha
                    );
                    $db->insert('usuario', [
                        'estabelecimento_id' => $establishmentId,
                        'email' => $email,
                        'password' => $hashedPassword,
                        'roles' => json_encode(['ROLE_ADMIN'], JSON_THROW_ON_ERROR),
                        'nome' => $nomeUsuario,
                        'ativo' => 0,
                    ]);

                    // Mantém os dados fiscais básicos sincronizados com a tabela já utilizada pelo MVP.
                    $db->insert('estabelecimento_configuracao', [
                        'estabelecimento_id' => $establishmentId,
                        'cnpj' => $documento,
                        'razao_social' => $razaoSocial,
                        'email_contabilidade' => null,
                        'aliquota_global' => null,
                    ]);

                    $db->insert('platform_establishment_billing', [
                        'estabelecimento_id' => $establishmentId,
                        'plano' => 'Mensal',
                        'valor_mensal' => number_format($monthlyPrice, 2, '.', ''),
                        'dia_vencimento' => 10,
                        'email_cobranca' => $emailEstabelecimento,
                        'trial_ate' => null,
                        'status_assinatura' => 'PENDING_PAYMENT',
                        'atualizado_em' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                    ]);

                    $reference = 'AG-' . (new \DateTimeImmutable())->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
                    $dueDate = (new \DateTimeImmutable('today +7 days'))->format('Y-m-d');
                    $db->insert('platform_invoice', [
                        'estabelecimento_id' => $establishmentId,
                        'referencia' => $reference,
                        'valor' => number_format($monthlyPrice, 2, '.', ''),
                        'vencimento_em' => $dueDate,
                        'status' => 'OPEN',
                        'gateway_invoice_id' => null,
                        'pago_em' => null,
                        'criado_em' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                    ]);
                    $invoiceId = (int) $db->lastInsertId();
                    $db->commit();
                } catch (UniqueConstraintViolationException) {
                    $db->rollBack();
                    $errors['geral'] = 'Já existe um cadastro com esse CNPJ ou e-mail. Confira os dados informados.';
                } catch (\Throwable $e) {
                    if ($db->isTransactionActive()) $db->rollBack();
                    throw $e;
                }

                if (!$errors) {
                    $emailSent = false;
                    $emailError = null;
                    $amount = 'R$ ' . number_format($monthlyPrice, 2, ',', '.');
                    $dueFormatted = (new \DateTimeImmutable($dueDate))->format('d/m/Y');
                    $instructionsHtml = nl2br(htmlspecialchars($paymentInstructions, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                    $html = sprintf(
                        '<h2>Fatura de adesão — AG Gestão Comercial</h2><p>Olá, %s.</p><p>Seu cadastro foi recebido. O acesso ao sistema ficará bloqueado até a confirmação do pagamento desta fatura.</p><table cellpadding="8" cellspacing="0" border="1"><tr><td>Fatura</td><td>%s</td></tr><tr><td>Estabelecimento</td><td>%s</td></tr><tr><td>Valor</td><td><strong>%s</strong></td></tr><tr><td>Vencimento</td><td>%s</td></tr><tr><td>Situação</td><td>EM ABERTO</td></tr></table><h3>Instruções para pagamento</h3><p>%s</p><p>Após a confirmação do pagamento, o acesso será liberado. Se já pagou, aguarde a conciliação ou entre em contato com a AG Apps.</p><p>Equipe AG Apps</p>',
                        htmlspecialchars($nomeUsuario, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                        htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                        htmlspecialchars($razaoSocial, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                        $amount,
                        $dueFormatted,
                        $instructionsHtml
                    );
                    $text = "Olá, {$nomeUsuario}.\n\nFatura AG Gestão Comercial: {$reference}\nEstabelecimento: {$razaoSocial}\nValor: {$amount}\nVencimento: {$dueFormatted}\nSituação: EM ABERTO\n\nInstruções para pagamento:\n{$paymentInstructions}\n\nO acesso será liberado somente após a confirmação do pagamento.\nEquipe AG Apps";

                    try {
                        $message = (new Email())
                            ->from($mailerFrom)
                            ->to($email)
                            ->subject('Sua primeira fatura — AG Gestão Comercial')
                            ->html($html)
                            ->text($text);
                        if ($emailEstabelecimento !== $email) {
                            $message->cc($emailEstabelecimento);
                        }
                        $mailer->send($message);
                        $emailSent = true;
                        $db->insert('platform_invoice_notification', [
                            'invoice_id' => $invoiceId,
                            'destinatario' => $email,
                            'canal' => 'EMAIL',
                            'enviado_em' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                            'resultado' => 'SENT',
                        ]);
                    } catch (\Throwable $e) {
                        $emailError = 'O cadastro e a fatura foram criados, mas o e-mail não pôde ser enviado. Verifique MAILER_DSN e PLATFORM_MAILER_FROM e reenvie pela plataforma.';
                        $db->insert('platform_invoice_notification', [
                            'invoice_id' => $invoiceId,
                            'destinatario' => $email,
                            'canal' => 'EMAIL',
                            'enviado_em' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                            'resultado' => 'ERROR',
                        ]);
                    }

                    return $this->render('registration/confirmation.html.twig', [
                        'reference' => $reference,
                        'amount' => $amount,
                        'dueDate' => $dueFormatted,
                        'email' => $email,
                        'emailSent' => $emailSent,
                        'emailError' => $emailError,
                    ]);
                }
            }
        }

        return $this->render('registration/new.html.twig', [
            'data' => $data,
            'errors' => $errors,
            'monthlyPrice' => $monthlyPrice,
            'registrationEnabled' => $monthlyPrice > 0,
        ]);
    }
    private function isValidCnpj(string $cnpj): bool
    {
        $cnpj = strtoupper(preg_replace('/[^A-Z0-9]/', '', $cnpj) ?? '');
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj)) return false;
        if (preg_match('/^(\w)\1{13}$/', $cnpj)) return false;

        // CNPJ numérico e alfanumérico: caracteres A-Z equivalem a ASCII - 48.
        $values = array_map(static fn(string $char): int => ord($char) - 48, str_split($cnpj));
        $weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $sum = 0;
        foreach ($weights1 as $i => $weight) $sum += $values[$i] * $weight;
        $remainder = $sum % 11;
        $firstDigit = $remainder < 2 ? 0 : 11 - $remainder;

        $weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $sum = 0;
        foreach ($weights2 as $i => $weight) $sum += $values[$i] * $weight;
        $sum += $firstDigit * $weights2[12];
        $remainder = $sum % 11;
        $secondDigit = $remainder < 2 ? 0 : 11 - $remainder;

        return $values[12] === $firstDigit && $values[13] === $secondDigit;
    }

}
