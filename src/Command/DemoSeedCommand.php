<?php

namespace App\Command;


use App\Module\Category\Entity\Category;
use App\Module\Product\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:demo-seed',
    description: 'Add a short description for your command',
)]
class DemoSeedCommand extends Command
{

    /**
     * Os valores de aliquota ficam zerados intencionalmente:
     * são dados comerciais fictícios, não uma parametrização fiscal.
     * O CFOP também fica nulo para não sugerir enquadramento tributário.
     */
    private const DEFAULT_CATEGORIES = [
        'Cimento e Argamassas',
        'Elétrica',
        'Hidráulica',
        'Ferramentas',
        'Pintura',
        'Fixação e Ferragens',
        'Materiais Básicos',
        'Segurança e EPI',
    ];

    /**
     * Catálogos específicos para nomes de categorias comuns.
     * Cada item: [nome, sku-base, custo, preço, estoque].
     */
    private const CATALOG = [
        'cimento e argamassas' => [
            ['Cimento CP II 50 kg', 'CIM-CP2-50', '31.50', '39.90', '80.000'],
            ['Argamassa AC-I 20 kg', 'ARG-ACI-20', '18.90', '26.90', '45.000'],
            ['Rejunte flexível 1 kg', 'REJ-FLEX-1', '5.80', '9.90', '60.000'],
        ],
        'eletrica' => [
            ['Fio flexível 2,5 mm - rolo 100 m', 'FIO-25-100', '139.00', '179.90', '12.000'],
            ['Tomada 2P+T 10 A', 'TOM-10A', '6.20', '11.90', '50.000'],
            ['Disjuntor monopolar 20 A', 'DISJ-20A', '12.50', '21.90', '30.000'],
        ],
        'hidraulica' => [
            ['Tubo PVC soldável 25 mm - 6 m', 'TUB-PVC-25', '19.90', '29.90', '25.000'],
            ['Joelho PVC soldável 25 mm', 'JOE-PVC-25', '1.20', '2.90', '100.000'],
            ['Torneira plástica para jardim', 'TOR-JARDIM', '12.00', '19.90', '18.000'],
        ],
        'ferramentas' => [
            ['Trena 5 metros', 'TRENA-5M', '12.90', '22.90', '20.000'],
            ['Martelo unha 27 mm', 'MART-27', '24.00', '39.90', '12.000'],
            ['Chave Philips média', 'CH-PH-M', '6.50', '12.90', '25.000'],
        ],
        'pintura' => [
            ['Tinta acrílica econômica 18 L', 'TINT-ACR-18', '189.00', '249.90', '10.000'],
            ['Rolo de lã 23 cm', 'ROLO-LA-23', '14.00', '24.90', '20.000'],
            ['Pincel para pintura 2 polegadas', 'PINC-2', '7.50', '13.90', '25.000'],
        ],
        'fixacao e ferragens' => [
            ['Prego com cabeça 18 x 27 - 1 kg', 'PREGO-1827', '14.50', '22.90', '30.000'],
            ['Parafuso sextavado 6 mm - unidade', 'PAR-SEX-6', '0.35', '0.90', '300.000'],
            ['Bucha de nylon 8 mm - pacote 10 un.', 'BUCHA-8-10', '2.80', '5.90', '60.000'],
        ],
        'materiais basicos' => [
            ['Areia média ensacada 20 kg', 'AREIA-20', '5.50', '9.90', '100.000'],
            ['Brita ensacada 20 kg', 'BRITA-20', '6.50', '11.90', '80.000'],
            ['Bloco de concreto  vedação', 'BLOCO-CONC', '2.10', '3.90', '250.000'],
        ],
        'seguranca e epi' => [
            ['Luva de proteção pigmentada', 'LUVA-PIG', '4.50', '8.90', '35.000'],
            ['Óculos de proteção incolor', 'OCULOS-INC', '5.90', '11.90', '20.000'],
            ['Capacete de segurança', 'CAPACETE', '21.00', '34.90', '10.000'],
        ],
        'bebidas' => [
            ['Água mineral sem gás 500 ml', 'AGUA-500', '1.10', '2.50', '48.000'],
            ['Refrigerante cola 2 L', 'REF-COLA-2L', '6.90', '10.99', '24.000'],
            ['Suco de uva integral 1 L', 'SUCO-UVA-1L', '8.50', '13.90', '12.000'],
        ],
        'mercearia' => [
            ['Arroz tipo 1 - pacote 5 kg', 'ARROZ-5KG', '21.90', '29.90', '30.000'],
            ['Feijão carioca - pacote 1 kg', 'FEIJAO-1KG', '6.80', '9.49', '40.000'],
            ['Óleo de soja 900 ml', 'OLEO-900', '5.20', '7.49', '36.000'],
        ],
        'limpeza' => [
            ['Detergente neutro 500 ml', 'DET-500', '1.65', '2.99', '60.000'],
            ['Água sanitária 1 L', 'AGUA-SAN-1L', '2.40', '4.49', '36.000'],
            ['Desinfetante lavanda 2 L', 'DESINF-2L', '4.90', '8.99', '24.000'],
        ],
        'higiene' => [
            ['Sabonete 85 g', 'SAB-85', '1.70', '3.49', '48.000'],
            ['Creme dental 90 g', 'CREME-90', '3.20', '5.99', '30.000'],
            ['Papel higiênico - pacote 4 rolos', 'PAPEL-4', '5.50', '9.49', '24.000'],
        ],
        'frios e laticinios' => [
            ['Leite integral 1 L', 'LEITE-1L', '4.20', '5.49', '36.000'],
            ['Margarina 500 g', 'MARG-500', '5.10', '7.49', '20.000'],
            ['Queijo muçarela - kg', 'QUEIJO-MU', '29.00', '42.90', '8.000'],
        ],
        'utilidades' => [
            ['Balde plástico 12 L', 'BALDE-12', '9.50', '16.90', '15.000'],
            ['Vassoura multiuso', 'VASS-MULTI', '8.00', '14.90', '18.000'],
            ['Pano de limpeza unidade', 'PANO-LIMP', '2.00', '4.49', '40.000'],
        ],
    ];


    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('ID do estabelecimento (estabelecimento_id utilizado no sistema).')] int $estabelecimento,
    ): int {

        $establishmentId = $estabelecimento;

        if ($establishmentId === false) {
            $io->error('Informe um ID de estabelecimento inteiro e maior que zero.');
            return Command::INVALID;
        }

        $categoryRepository = $this->em->getRepository(Category::class);
        $productRepository = $this->em->getRepository(Product::class);

        $categories = $categoryRepository->findBy(
            ['estabelecimentoId' => $establishmentId],
            ['nome' => 'ASC']
        );

        if ($categories === []) {
            $io->note('Nenhuma categoria encontrada. Criando categorias demonstrativas.');

            foreach (self::DEFAULT_CATEGORIES as $name) {
                $category = (new Category())
                    ->setNome($name)
                    ->setAtivo(true)
                    ->setEstabelecimentoId($establishmentId);

                $this->em->persist($category);
                $categories[] = $category;
            }

            $this->em->flush();
        }

        $created = 0;
        $skipped = 0;

        foreach ($categories as $category) {
            $categoryName = $this->normalize($category->getNome());
            $items = $this->findCatalogForCategory($categoryName);

            foreach ($items as $index => $item) {
                [$name, $skuBase, $cost, $price, $stock] = $item;
                $sku = sprintf('DEMO-%d-%s', $category->getId(), $skuBase);

                // Torna o comando idempotente: executar novamente não duplica estes SKUs.
                $alreadyExists = $productRepository->findOneBy([
                    'estabelecimentoId' => $establishmentId,
                    'sku' => $sku,
                ]);

                if ($alreadyExists !== null) {
                    ++$skipped;
                    continue;
                }

                $product = (new Product())
                    ->setEstabelecimentoId($establishmentId)
                    ->setCategoriaId($category->getId())
                    ->setNome($name)
                    ->setSku($sku)
                    ->setEan(null)
                    ->setCusto($cost)
                    ->setPreco($price)
                    ->setAliquota('0.0000')
                    ->setEstoque($stock)
                    ->setCfop(null)
                    ->setAtivo(true);

                $this->em->persist($product);
                ++$created;
            }

            $io->text(sprintf(
                'Categoria "%s": %d produtos de demonstração verificados.',
                $category->getNome(),
                count($items)
            ));
        }

        $this->em->flush();

        $io->success(sprintf(
            'Carga concluída para o estabelecimento %d. Produtos criados: %d. Já existentes/ignorados: %d. Categorias processadas: %d.',
            $establishmentId,
            $created,
            $skipped,
            count($categories)
        ));

        $io->warning(
            'Dados fictícios para demonstração. Alíquotas zeradas e CFOP não informado de propósito: configure a tributação correta antes de emitir documentos fiscais.'
        );

        return Command::SUCCESS;
    }


    /**
     * Devolve três produtos adequados à categoria; se o nome não for reconhecido,
     * usa nomes genéricos claramente identificados como demonstração.
     */
    private function findCatalogForCategory(string $normalizedCategory): array
    {
        foreach (self::CATALOG as $knownName => $items) {
            if (
                $normalizedCategory === $knownName
                || str_contains($normalizedCategory, $knownName)
                || str_contains($knownName, $normalizedCategory)
            ) {
                return $items;
            }
        }

        $label = trim($normalizedCategory) !== ''
            ? mb_convert_case($normalizedCategory, MB_CASE_TITLE, 'UTF-8')
            : 'Categoria';

        return [
            ["Produto demonstrativo 01 - {$label}", 'GEN-001', '10.00', '15.90', '20.000'],
            ["Produto demonstrativo 02 - {$label}", 'GEN-002', '18.00', '26.90', '15.000'],
            ["Produto demonstrativo 03 - {$label}", 'GEN-003', '25.00', '36.90', '10.000'],
        ];
    }

    private function normalize(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        return mb_strtolower($ascii !== false ? $ascii : $value);
    }
}
