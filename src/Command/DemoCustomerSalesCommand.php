<?php
declare(strict_types=1);

namespace App\Command;

use App\Module\Cashier\Entity\CashMovement;
use App\Module\Customer\Entity\Customer;
use App\Module\Customer\Entity\CustomerAddress;
use App\Module\Establishment\Entity\EstablishmentSetting;
use App\Module\Payment\Entity\Payment;
use App\Module\Product\Entity\Product;
use App\Module\Product\Service\PriceCalculator;
use App\Module\Sales\Entity\Sale;
use App\Module\Sales\Entity\SaleDelivery;
use App\Module\Sales\Entity\SaleItem;
use App\Module\Security\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gera clientes e vendas fictícios para testar cadastro, PDV, relatórios e caixa.
 *
 * Pré-requisitos: ao menos um usuário e produtos ativos no estabelecimento
 * (produtos: rode antes o app:demo-seed). Não roda em produção.
 *
 * Exemplo: php bin/console app:demo:clientes-vendas 1 --clientes=20 --vendas=40 --dias=30
 */
#[AsCommand(
    name: 'app:demo:clientes-vendas',
    description: 'Cria clientes e vendas fictícios (com e sem cliente, entrega e pagamentos) para testes.',
)]
final class DemoCustomerSalesCommand extends Command
{
    private const NOMES = ['Ana', 'Bruno', 'Carla', 'Diego', 'Elaine', 'Fábio', 'Gabriela', 'Henrique', 'Isabela', 'João',
        'Karina', 'Lucas', 'Mariana', 'Nelson', 'Olívia', 'Paulo', 'Renata', 'Sérgio', 'Tatiane', 'Vitor'];
    private const SOBRENOMES = ['Silva', 'Souza', 'Oliveira', 'Santos', 'Pereira', 'Costa', 'Rodrigues', 'Almeida',
        'Nascimento', 'Lima', 'Araújo', 'Ferreira', 'Gomes', 'Ribeiro', 'Carvalho', 'Teixeira'];
    private const LOGRADOUROS = ['Rua das Flores', 'Avenida Brasil', 'Rua Minas Gerais', 'Rua Sete de Setembro',
        'Avenida Central', 'Rua dos Ipês', 'Travessa São José', 'Rua Tiradentes'];
    private const BAIRROS = ['Centro', 'Jardim América', 'Santa Luzia', 'Vila Nova', 'Bela Vista', 'São Pedro'];
    private const CIDADES = ['Santa Luzia', 'Belo Horizonte', 'Contagem', 'Betim', 'Sete Lagoas'];
    private const DDDS = ['31', '32', '33', '34', '35', '38'];
    private const FORMAS = ['DINHEIRO', 'CREDITO', 'DEBITO', 'PIX'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PriceCalculator $calculator,
        #[Autowire('%kernel.environment%')] private readonly string $ambiente,
    ) {
        parent::__construct();
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('ID do estabelecimento (estabelecimento_id).')] int $estabelecimento,
        #[Option('Quantidade de clientes a criar.')] int $clientes = 20,
        #[Option('Quantidade de vendas a criar.')] int $vendas = 40,
        #[Option('Período, em dias, em que as vendas serão distribuídas.')] int $dias = 30,
    ): int {
        if ($this->ambiente === 'prod') {
            $io->error('Este comando não pode ser executado em produção.');
            return Command::FAILURE;
        }
        if ($estabelecimento <= 0 || $clientes < 0 || $vendas < 0 || $dias <= 0) {
            $io->error('Informe um estabelecimento maior que zero, e quantidades e período válidos.');
            return Command::INVALID;
        }

        $usuario = $this->em->getRepository(User::class)->findOneBy(['estabelecimentoId' => $estabelecimento]);
        if ($usuario === null) {
            $io->error('Nenhum usuário cadastrado para este estabelecimento. Crie um usuário antes de gerar vendas.');
            return Command::FAILURE;
        }

        $produtos = $this->em->getRepository(Product::class)->findBy(['estabelecimentoId' => $estabelecimento, 'ativo' => true]);
        if ($produtos === []) {
            $io->error('Nenhum produto ativo. Rode antes: php bin/console app:demo-seed '.$estabelecimento);
            return Command::FAILURE;
        }

        $aliquota = $this->em->find(EstablishmentSetting::class, $estabelecimento)?->getAliquotaGlobal();

        $criados = $this->criarClientes($estabelecimento, $clientes);
        $io->text(sprintf('%d cliente(s) criado(s).', $criados));

        $clientesAtivos = $this->em->getRepository(Customer::class)->findBy(
            ['estabelecimentoId' => $estabelecimento, 'ativo' => true]
        );

        $gerados = $this->criarVendas($estabelecimento, $usuario, $clientesAtivos, $produtos, $aliquota, $vendas, $dias);
        $io->text(sprintf('%d venda(s) criada(s).', $gerados));

        $io->success(sprintf(
            'Carga de teste concluída para o estabelecimento %d: %d cliente(s) e %d venda(s).',
            $estabelecimento,
            $criados,
            $gerados
        ));
        $io->note('Dados fictícios: e-mails usam o domínio example.com e CPFs são gerados apenas com dígitos válidos, sem relação com pessoas reais.');

        return Command::SUCCESS;
    }

    private function criarClientes(int $tenant, int $quantidade): int
    {
        $criados = 0;
        for ($i = 0; $i < $quantidade; $i++) {
            $cpf = $this->cpfInedito($tenant);
            if ($cpf === null) {
                break;
            }

            $nome = self::NOMES[array_rand(self::NOMES)].' '.self::SOBRENOMES[array_rand(self::SOBRENOMES)];
            $cliente = (new Customer())
                ->setEstabelecimentoId($tenant)
                ->setNome($nome)
                ->setCpf($cpf)
                ->setRg((string) random_int(10000000, 99999999))
                ->setDataNascimento((new \DateTimeImmutable('today'))->modify('-'.random_int(18 * 365, 80 * 365).' days'))
                ->setTelefone(self::DDDS[array_rand(self::DDDS)].'9'.random_int(10000000, 99999999))
                ->setEmail($this->emailPara($nome))
                ->setReceberEmail(random_int(0, 1) === 1)
                // Alguns clientes inativos, para testar o filtro de ativos no PDV.
                ->setAtivo($i % 10 !== 9);

            $cidade = self::CIDADES[array_rand(self::CIDADES)];
            $endereco = (new CustomerAddress())
                ->setTipo('ENTREGA')
                ->setCep(str_pad((string) random_int(30000000, 39999999), 8, '0', STR_PAD_LEFT))
                ->setLogradouro(self::LOGRADOUROS[array_rand(self::LOGRADOUROS)])
                ->setNumero((string) random_int(1, 2000))
                ->setComplemento(random_int(0, 3) === 0 ? 'Apto '.random_int(101, 905) : null)
                ->setBairro(self::BAIRROS[array_rand(self::BAIRROS)])
                ->setCidade($cidade)
                ->setUf('MG');
            $cliente->addEndereco($endereco);

            $this->em->persist($cliente);
            $criados++;
        }
        $this->em->flush();

        return $criados;
    }

    /**
     * @param Customer[] $clientes
     * @param Product[]  $produtos
     */
    private function criarVendas(
        int $tenant,
        User $usuario,
        array $clientes,
        array $produtos,
        ?string $aliquota,
        int $quantidade,
        int $dias,
    ): int {
        $gerados = 0;
        $agora = new \DateTimeImmutable('now');

        for ($i = 0; $i < $quantidade; $i++) {
            // Cerca de 30% das vendas sem cliente (consumidor final).
            $cliente = (!$clientes || random_int(1, 10) <= 3) ? null : $clientes[array_rand($clientes)];
            // Estado de entrega é por venda: zera a cada iteração para não herdar da venda anterior.
            $entrega = false;
            $endereco = null;

            // Itens: centavos, para que pagamentos somem exatamente o total.
            $itens = [];
            $subtotal = 0;
            foreach ((array) array_rand($produtos, random_int(1, min(4, count($produtos)))) as $idx) {
                $produto = $produtos[$idx];
                $qtd = random_int(1, 3);
                $unitCents = (int) round((float) $this->calculator->calculate($produto, $aliquota) * 100);
                $linhaCents = $unitCents * $qtd;
                $subtotal += $linhaCents;
                $itens[] = [$produto, $qtd, $unitCents, $linhaCents];
            }
            if ($subtotal <= 0) {
                continue;
            }

            // Desconto em cerca de 20% das vendas, até 10% do subtotal.
            $desconto = random_int(1, 5) === 1 ? random_int(0, intdiv($subtotal, 10)) : 0;
            $total = $subtotal - $desconto;

            // Uma forma de pagamento, ou duas com valores divididos.
            $dividido = random_int(0, 4) === 0;
            $pagamentos = [];
            if (!$dividido) {
                $pagamentos[] = [self::FORMAS[array_rand(self::FORMAS)], $total];
            } else {
                [$formaA, $formaB] = array_rand(self::FORMAS, 2);
                $primeiro = intdiv($total * random_int(30, 70), 100);
                $pagamentos[] = [self::FORMAS[$formaA], $primeiro];
                $pagamentos[] = [self::FORMAS[$formaB], $total - $primeiro];
            }

            $criadaEm = $agora->modify('-'.random_int(0, $dias * 86400).' seconds');
            $venda = (new Sale())
                ->setEstabelecimentoId($tenant)
                ->setNumero('T'.$criadaEm->format('ymdHis').bin2hex(random_bytes(2)))
                ->setCriadaEm($criadaEm)
                ->setSubtotal($this->reais($subtotal))
                ->setDesconto($this->reais($desconto))
                ->setTotal($this->reais($total))
                ->setUsuarioId($usuario->getId());

            if ($cliente !== null) {
                $endereco = $cliente->getEnderecoEntrega();
                // Entrega em cerca de 40% das vendas com cliente que tem endereço cadastrado.
                $entrega = $endereco !== null && random_int(1, 5) <= 2;
                $venda->setCliente($cliente)
                    ->setClienteNome($cliente->getNome())
                    ->setClienteCpf($cliente->getCpf())
                    ->setClienteEmail($cliente->getEmail())
                    ->setEnviarNotaEmail($cliente->isReceberEmail() && $cliente->getEmail() !== null)
                    ->setTipoAtendimento($entrega ? 'ENTREGA' : 'BALCAO');
            }

            $this->em->persist($venda);

            if ($entrega && $endereco !== null) {
                $this->em->persist((new SaleDelivery())->setVenda($venda)
                    ->setCep($endereco->getCep())->setLogradouro($endereco->getLogradouro())
                    ->setNumero($endereco->getNumero())->setComplemento($endereco->getComplemento())
                    ->setBairro($endereco->getBairro())->setCidade($endereco->getCidade())
                    ->setUf($endereco->getUf()));
            }

            foreach ($itens as [$produto, $qtd, $unitCents, $linhaCents]) {
                $this->em->persist((new SaleItem())->setVenda($venda)->setProdutoId($produto->getId())
                    ->setDescricao($produto->getNome())->setQuantidade(number_format($qtd, 3, '.', ''))
                    ->setPrecoUnitario($this->reais($unitCents))->setTotal($this->reais($linhaCents)));
            }

            foreach ($pagamentos as [$forma, $valor]) {
                $this->em->persist((new Payment())->setVenda($venda)->setForma($forma)->setValor($this->reais($valor)));
                $this->em->persist((new CashMovement())->setEstabelecimentoId($tenant)
                    ->setOcorridaEm($criadaEm)->setTipo('ENTRADA')->setOrigem($forma)
                    ->setValor($this->reais($valor))->setDescricao('Recebimento venda '.$venda->getNumero())
                    ->setVenda($venda));
            }

            $gerados++;
            if ($gerados % 50 === 0) {
                $this->em->flush();
            }
        }
        $this->em->flush();

        return $gerados;
    }

    private function reais(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    /** Gera CPF com dígitos verificadores válidos e que ainda não existe no estabelecimento. */
    private function cpfInedito(int $tenant): ?string
    {
        for ($tentativa = 0; $tentativa < 50; $tentativa++) {
            $n = [];
            do {
                $n = [];
                for ($i = 0; $i < 9; $i++) {
                    $n[] = random_int(0, 9);
                }
            } while (count(array_unique($n)) === 1);

            for ($t = 9; $t < 11; $t++) {
                $soma = 0;
                for ($c = 0; $c < $t; $c++) {
                    $soma += $n[$c] * (($t + 1) - $c);
                }
                $n[$t] = ((10 * $soma) % 11) % 10;
            }

            $cpf = implode('', $n);
            if ($this->em->getRepository(Customer::class)->findOneBy(['estabelecimentoId' => $tenant, 'cpf' => $cpf]) === null) {
                return $cpf;
            }
        }

        return null;
    }

    private function emailPara(string $nome): string
    {
        $base = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome) ?: $nome;
        $base = strtolower(str_replace(' ', '.', $base));

        return $base.random_int(1, 999).'@example.com';
    }
}
