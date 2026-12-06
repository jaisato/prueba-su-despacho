<?php

declare(strict_types=1);

namespace Tests\Api\Domain\Dto\Common\Paginacion;

use Api\Domain\Dto\Common\Paginacion\PaginacionNumerada\PaginacionNumeradaItemDto;
use Api\Domain\Dto\Common\Paginacion\PaginacionNumeradaDto;
use App\Domain\ValueObject\Quantity;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

use function array_filter;
use function array_map;
use function array_values;
use function count;
use function range;

/**
 * `indiceInicio` e `indiceFinal` son el primer y el último elemento de la
 * página, contados desde 1, para el texto "Mostrando del 21 al 25 de 25".
 * Se calculaban como (página - 1) * tamaño y página * tamaño: la página 2 de
 * 10 en 10 empezaba en el 10, y la última página (o la única) terminaba en un
 * múltiplo del tamaño aunque hubiera menos elementos.
 */
final class PaginacionNumeradaDtoTest extends TestCase
{
    /**
     * @dataProvider paginas
     */
    public function testLosIndicesSonElPrimerYElUltimoElementoDeLaPagina(
        int $total,
        int $porPagina,
        int $pagina,
        int $inicio,
        int $final
    ): void {
        $dto = PaginacionNumeradaDto::fromData(
            $this->urlGenerator(),
            Quantity::fromInt($total),
            Quantity::fromInt($total),
            $porPagina,
            $pagina,
            'api_products_list',
            ['pagina' => $pagina, 'resultadosPorPagina' => $porPagina]
        );

        self::assertNotNull($dto);
        self::assertSame($inicio, $dto->indiceInicio);
        self::assertSame($final, $dto->indiceFinal);
    }

    /**
     * @return iterable<string, array{int, int, int, int, int}>
     */
    public static function paginas(): iterable
    {
        yield 'una sola página, incompleta' => [3, 10, 1, 1, 3];
        yield 'una sola página, completa' => [10, 10, 1, 1, 10];
        yield 'primera de varias' => [25, 10, 1, 1, 10];
        yield 'una del medio' => [25, 10, 2, 11, 20];
        yield 'la última, incompleta' => [25, 10, 3, 21, 25];
        yield 'más allá de la última' => [25, 10, 4, 0, 0];
    }

    public function testLosEnlacesLlevanLosParametrosDelListado(): void
    {
        $dto = PaginacionNumeradaDto::fromData(
            $this->urlGenerator(),
            Quantity::fromInt(25),
            Quantity::fromInt(25),
            10,
            2,
            'api_products_list',
            ['pagina' => 2, 'resultadosPorPagina' => 10, 'name' => 'mesa', 'orden' => 'fechaCreacion_asc']
        );

        self::assertNotNull($dto);
        self::assertSame('/api/productos/1/10?name=mesa&orden=fechaCreacion_asc', $dto->anterior?->url);
        self::assertSame('/api/productos/3/10?name=mesa&orden=fechaCreacion_asc', $dto->siguiente?->url);
    }

    /**
     * `paginas` enumera una ventana de páginas alrededor de la actual, no
     * todas: el tamaño de página lo elige el cliente (desde 1), y con todas
     * la respuesta crecía con el catálogo -una URL por producto con
     * `/api/productos/1/1`-.
     *
     * @dataProvider ventanas
     */
    public function testLasPaginasSonUnaVentanaAlrededorDeLaActual(
        int $total,
        int $pagina,
        int $primera,
        int $ultima
    ): void {
        $dto = PaginacionNumeradaDto::fromData(
            $this->urlGenerator(),
            Quantity::fromInt($total),
            Quantity::fromInt($total),
            1,
            $pagina,
            'api_products_list',
            ['pagina' => $pagina, 'resultadosPorPagina' => 1]
        );

        self::assertNotNull($dto);
        $numeros = array_map(
            static fn (PaginacionNumeradaItemDto $item): int => $item->pagina,
            $dto->paginas
        );
        $activas = array_map(
            static fn (PaginacionNumeradaItemDto $item): int => $item->pagina,
            array_values(array_filter(
                $dto->paginas,
                static fn (PaginacionNumeradaItemDto $item): bool => $item->activa
            ))
        );

        self::assertSame(range($primera, $ultima), $numeros);
        self::assertLessThanOrEqual(PaginacionNumeradaDto::PAGINAS_EN_LA_VENTANA, count($numeros));
        self::assertSame($pagina <= $total ? [$pagina] : [], $activas);
        self::assertSame('/api/productos/' . $ultima . '/1', $dto->paginas[count($dto->paginas) - 1]->url);
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function ventanas(): iterable
    {
        yield 'menos páginas que la ventana' => [3, 2, 1, 3];
        yield 'tantas como la ventana' => [10, 10, 1, 10];
        yield 'la primera de muchas' => [100000, 1, 1, 10];
        yield 'una del medio' => [100000, 500, 495, 504];
        yield 'cerca del final' => [100000, 99998, 99991, 100000];
        yield 'la última' => [100000, 100000, 99991, 100000];
        yield 'más allá de la última' => [100000, 100050, 99991, 100000];
    }

    public function testAnteriorYSiguienteSonLasContiguasAunqueLaVentanaNoLasEmpiece(): void
    {
        $dto = PaginacionNumeradaDto::fromData(
            $this->urlGenerator(),
            Quantity::fromInt(1000),
            Quantity::fromInt(1000),
            1,
            500,
            'api_products_list',
            ['pagina' => 500, 'resultadosPorPagina' => 1]
        );

        self::assertNotNull($dto);
        self::assertSame(499, $dto->anterior?->pagina);
        self::assertSame(501, $dto->siguiente?->pagina);
        self::assertSame(1000, $dto->totalFiltrado);
    }

    private function urlGenerator(): UrlGenerator
    {
        $routes = new RouteCollection();
        $routes->add('api_products_list', new Route('/api/productos/{pagina}/{resultadosPorPagina}'));

        return new UrlGenerator($routes, new RequestContext());
    }
}
