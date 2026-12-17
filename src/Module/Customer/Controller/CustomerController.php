<?php
declare(strict_types=1);

namespace App\Module\Customer\Controller;

use App\Module\Customer\Entity\Customer;
use App\Module\Customer\Entity\CustomerAddress;
use App\Module\Shared\Http\AjaxResponder;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/clientes')]
#[\App\Module\Platform\Billing\Gate\PlanoRecurso('clientes')]
final class CustomerController extends AbstractController
{
    private const CSRF_EXPIRADO = 'Sua sessão de formulário expirou. Recarregue a página e tente novamente.';
    private const CSRF_FORM = 'customer_form';
    private const UFS = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB',
        'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    #[Route('', name: 'customer_index', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $items = $em->getRepository(Customer::class)->findBy(
            ['estabelecimentoId' => $this->getUser()->getEstabelecimentoId()],
            ['nome' => 'ASC']
        );

        return $this->render('customer/index.html.twig', ['items' => $items]);
    }

    #[Route('/novo', name: 'customer_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        return $this->handleForm($request, $em, new Customer(), $this->generateUrl('customer_new'), false);
    }

    #[Route('/{id}/editar', name: 'customer_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(Customer $item, Request $request, EntityManagerInterface $em): Response
    {
        if ($item->getEstabelecimentoId() !== $this->getUser()->getEstabelecimentoId()) {
            throw $this->createNotFoundException();
        }

        return $this->handleForm(
            $request,
            $em,
            $item,
            $this->generateUrl('customer_edit', ['id' => $item->getId()]),
            true
        );
    }

    #[Route('/{id}/status', name: 'customer_status', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function status(Customer $item, Request $request, EntityManagerInterface $em): Response
    {
        $ajax = AjaxResponder::isAjax($request);
        if ($item->getEstabelecimentoId() !== $this->getUser()->getEstabelecimentoId()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('customer_status_'.$item->getId(), (string) $request->request->get('_token'))) {
            if ($ajax) return AjaxResponder::error(self::CSRF_EXPIRADO, 403);
            throw $this->createAccessDeniedException();
        }

        $item->setAtivo(!$item->isAtivo());
        $em->flush();

        if ($ajax) {
            return AjaxResponder::success(
                $item->isAtivo() ? 'Cliente ativado.' : 'Cliente desativado.',
                ['ativo' => $item->isAtivo()]
            );
        }

        return $this->redirectToRoute('customer_index');
    }

    private function handleForm(
        Request $request,
        EntityManagerInterface $em,
        Customer $item,
        string $action,
        bool $editing
    ): Response {
        $tenant = $this->getUser()->getEstabelecimentoId();
        $error = null;
        $values = $this->valuesFrom($item);

        if ($request->isMethod('POST')) {
            $ajax = AjaxResponder::isAjax($request);
            if (!$this->isCsrfTokenValid(self::CSRF_FORM, (string) $request->request->get('_token'))) {
                if ($ajax) return AjaxResponder::error(self::CSRF_EXPIRADO, 403);
                throw $this->createAccessDeniedException();
            }

            $values = $this->readInput($request);
            $errors = $this->validate($values, $em, $item, $tenant);

            if ($errors === []) {
                $this->apply($item, $values, $tenant);
                try {
                    $em->persist($item);
                    $em->flush();
                } catch (UniqueConstraintViolationException) {
                    // Corrida entre dois cadastros com o mesmo CPF: a constraint do banco é a última barreira.
                    $errors = ['cpf' => 'Já existe um cliente com este CPF.'];
                }
            }

            if ($errors === []) {
                $message = $editing ? 'Cliente atualizado com sucesso.' : 'Cliente cadastrado com sucesso.';
                if ($ajax) {
                    return AjaxResponder::success($message, ['redirect' => $this->generateUrl('customer_index')]);
                }
                return $this->redirectToRoute('customer_index');
            }

            if ($ajax) return AjaxResponder::error('Revise os campos destacados.', 422, $errors);
            $error = 'Revise os campos destacados.';
        }

        return $this->render('customer/form.html.twig', [
            'values'  => $values,
            'error'   => $error,
            'editing' => $editing,
            'action'  => $action,
            'ufs'     => self::UFS,
        ]);
    }

    /** Valores exibidos no formulário (GET) — para novo cliente, os padrões. */
    private function valuesFrom(Customer $c): array
    {
        $e = $c->getEnderecoEntrega();

        return [
            'nome'            => $c->getNome(),
            'cpf'             => $c->getCpf(),
            'rg'              => $c->getRg() ?? '',
            'data_nascimento' => $c->getDataNascimento()?->format('Y-m-d') ?? '',
            'telefone'        => $c->getTelefone() ?? '',
            'email'           => $c->getEmail() ?? '',
            'receber_email'   => $c->isReceberEmail(),
            'cep'             => $e?->getCep() ?? '',
            'logradouro'      => $e?->getLogradouro() ?? '',
            'numero'          => $e?->getNumero() ?? '',
            'complemento'     => $e?->getComplemento() ?? '',
            'bairro'          => $e?->getBairro() ?? '',
            'cidade'          => $e?->getCidade() ?? '',
            'uf'              => $e?->getUf() ?? '',
        ];
    }

    /** Lê o POST e normaliza: documentos e telefone ficam só com dígitos. */
    private function readInput(Request $request): array
    {
        $r = $request->request;
        $text = static fn (string $key): string => trim((string) $r->get($key, ''));
        $digits = static fn (string $key): string => preg_replace('/\D+/', '', (string) $r->get($key, '')) ?? '';

        return [
            'nome'            => preg_replace('/\s+/', ' ', $text('nome')) ?? '',
            'cpf'             => $digits('cpf'),
            'rg'              => $text('rg'),
            'data_nascimento' => $text('data_nascimento'),
            'telefone'        => $digits('telefone'),
            'email'           => mb_strtolower($text('email')),
            'receber_email'   => $r->getBoolean('receber_email'),
            'cep'             => $digits('cep'),
            'logradouro'      => $text('logradouro'),
            'numero'          => $text('numero'),
            'complemento'     => $text('complemento'),
            'bairro'          => $text('bairro'),
            'cidade'          => $text('cidade'),
            'uf'              => mb_strtoupper($text('uf')),
        ];
    }

    private function validate(array $v, EntityManagerInterface $em, Customer $item, int $tenant): array
    {
        $e = [];

        if ($v['nome'] === '' || mb_strlen($v['nome']) > 160) {
            $e['nome'] = 'Informe o nome completo (até 160 caracteres).';
        } elseif (!str_contains($v['nome'], ' ')) {
            $e['nome'] = 'Informe nome e sobrenome.';
        }

        if (!$this->isValidCpf($v['cpf'])) {
            $e['cpf'] = 'Informe um CPF válido.';
        } else {
            $existente = $em->getRepository(Customer::class)->findOneBy([
                'estabelecimentoId' => $tenant,
                'cpf'               => $v['cpf'],
            ]);
            if ($existente !== null && $existente !== $item) {
                $e['cpf'] = 'Já existe um cliente com este CPF.';
            }
        }

        if ($v['rg'] === '' || mb_strlen($v['rg']) > 20) {
            $e['rg'] = 'Informe o RG (até 20 caracteres).';
        }

        $nascimento = \DateTimeImmutable::createFromFormat('!Y-m-d', $v['data_nascimento']);
        if (!$nascimento || $nascimento->format('Y-m-d') !== $v['data_nascimento']) {
            $e['data_nascimento'] = 'Informe uma data de nascimento válida.';
        } elseif ($nascimento > new \DateTimeImmutable('today')) {
            $e['data_nascimento'] = 'A data de nascimento não pode ser futura.';
        } elseif ($nascimento < new \DateTimeImmutable('-120 years')) {
            $e['data_nascimento'] = 'Confira a data de nascimento.';
        }

        if (!preg_match('/^\d{10,11}$/', $v['telefone'])) {
            $e['telefone'] = 'Informe o telefone com DDD (10 ou 11 dígitos).';
        }

        if ($v['email'] === '' || mb_strlen($v['email']) > 180 || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $e['email'] = 'Informe um e-mail válido. Ele é usado para receber as notas fiscais.';
        }

        if (!preg_match('/^\d{8}$/', $v['cep'])) {
            $e['cep'] = 'Informe um CEP com 8 dígitos.';
        }
        if ($v['logradouro'] === '' || mb_strlen($v['logradouro']) > 160) {
            $e['logradouro'] = 'Informe o logradouro (até 160 caracteres).';
        }
        if ($v['numero'] === '' || mb_strlen($v['numero']) > 20) {
            $e['numero'] = 'Informe o número (até 20 caracteres).';
        }
        if (mb_strlen($v['complemento']) > 100) {
            $e['complemento'] = 'O complemento aceita até 100 caracteres.';
        }
        if ($v['bairro'] === '' || mb_strlen($v['bairro']) > 100) {
            $e['bairro'] = 'Informe o bairro.';
        }
        if ($v['cidade'] === '' || mb_strlen($v['cidade']) > 100) {
            $e['cidade'] = 'Informe a cidade.';
        }
        if (!in_array($v['uf'], self::UFS, true)) {
            $e['uf'] = 'Selecione uma UF válida.';
        }

        return $e;
    }

    private function apply(Customer $item, array $v, int $tenant): void
    {
        $item->setNome($v['nome'])
            ->setCpf($v['cpf'])
            ->setRg($v['rg'])
            ->setDataNascimento(new \DateTimeImmutable($v['data_nascimento']))
            ->setTelefone($v['telefone'])
            ->setEmail($v['email'])
            ->setReceberEmail($v['receber_email'])
            ->setEstabelecimentoId($tenant);

        if ($item->getId() === null) {
            $item->setAtivo(true);
        }

        // Um cliente tem um endereço de entrega obrigatório: atualiza o existente ou cria o primeiro.
        $endereco = $item->getEnderecoEntrega() ?? (new CustomerAddress())->setTipo('ENTREGA');
        $endereco->setCep($v['cep'])
            ->setLogradouro($v['logradouro'])
            ->setNumero($v['numero'])
            ->setComplemento($v['complemento'] !== '' ? $v['complemento'] : null)
            ->setBairro($v['bairro'])
            ->setCidade($v['cidade'])
            ->setUf($v['uf']);
        $item->addEndereco($endereco);
    }

    /** Validação oficial de CPF (dígitos verificadores). */
    private function isValidCpf(string $cpf): bool
    {
        if (!preg_match('/^\d{11}$/', $cpf) || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($c = 0; $c < $t; $c++) {
                $sum += (int) $cpf[$c] * (($t + 1) - $c);
            }
            $digit = ((10 * $sum) % 11) % 10;
            if ((int) $cpf[$t] !== $digit) {
                return false;
            }
        }

        return true;
    }
}
