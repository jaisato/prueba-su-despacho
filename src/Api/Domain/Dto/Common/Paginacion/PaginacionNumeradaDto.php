<?php

declare(strict_types=1);

namespace Api\Domain\Dto\Common\Paginacion;

use Api\Domain\Dto\Common\Paginacion\PaginacionNumerada\PaginacionNumeradaItemDto;
use Api\Domain\Dto\Common\PaginacionDto;
use Api\Infrastructure\Service\Paginacion\PaginacionService;
use App\Domain\ValueObject\Quantity;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function intdiv;
use function max;
use function min;
use function round;

final class PaginacionNumeradaDto extends PaginacionDto
{
    /**
     * Cuántas páginas enumera `paginas` como mucho: una ventana de páginas
     * consecutivas alrededor de la actual (ver ventana()).
     *
     * Enumeraba todas. El listado es público y el tamaño de página lo elige
     * quien llama (desde 1), así que `/api/productos/1/1` sobre un catálogo
     * de N productos generaba N URLs y un JSON proporcional al tamaño de la
     * tabla en cada petición: con 100.000 productos, 100.000 enlaces para
     * enseñar uno. La ventana deja la respuesta acotada sea cual sea el
     * catálogo; `anterior` y `siguiente` siguen llevando a las contiguas.
     */
    public const PAGINAS_EN_LA_VENTANA = 10;

    public int $paginaActual;

    private function __construct(
        public ?PaginacionNumeradaItemDto $anterior,
        public ?PaginacionNumeradaItemDto $siguiente,
        public array $paginas,
        // El total de elementos sin filtrar y filtrados, junto con el índice de inicio y final,
        // sirven para generar el texto "Mostrando del 1 al 20 de 2345 elementos"
        public int $total,
        public int $totalFiltrado,
        public int $indiceInicio,
        public int $indiceFinal,
    ) {
    }

    public static function fromData(
        UrlGeneratorInterface $urlGenerator,
        Quantity $elementosTotalFiltrado,
        Quantity $elementosTotal,
        int $elementosPorPagina,
        int $paginaActual,
        string $url,
        array $urlParams = []
    ): ?self {
        $paginaAnterior  = null;
        $paginaSiguiente = null;

        // The first and last element of the page, counted from 1 ("Mostrando
        // del 21 al 25 de 25"). They used to be (page - 1) * size and
        // page * size: page 2 of ten started at 10, and the last page (or the
        // only one) ended on a multiple of the page size whatever was left.
        // A page past the last one shows nothing: 0 and 0.
        $desplazamiento = $elementosPorPagina * ($paginaActual - 1);
        $totalFiltrado  = $elementosTotalFiltrado->asInt();
        $indiceInicio   = $desplazamiento < $totalFiltrado ? $desplazamiento + 1 : 0;
        $indiceFinal    = $desplazamiento < $totalFiltrado
            ? min($desplazamiento + $elementosPorPagina, $totalFiltrado)
            : 0;

        if ($paginaActual > 1) {
            $paginaAnterior = new PaginacionNumeradaItemDto(
                $paginaActual - 1,
                self::buildPageUrl(
                    $urlGenerator,
                    $paginaActual - 1,
                    $url,
                    $urlParams
                ),
                false
            );
        }

        $numeroPaginas = PaginacionService::getNumeroDePaginasFromLimitAndElementosTotales(
            $elementosPorPagina,
            $elementosTotalFiltrado->asInt()
        );

        if ($numeroPaginas === 1) {
            $dto = new self(
                $paginaAnterior,
                $paginaSiguiente,
                [],
                $elementosTotal->asInt(),
                $elementosTotalFiltrado->asInt(),
                $indiceInicio,
                $indiceFinal
            );

            $dto->paginaActual = $paginaActual;

            return $dto;
        }

        if ($numeroPaginas > $paginaActual) {
            $paginaSiguiente = new PaginacionNumeradaItemDto(
                $paginaActual + 1,
                self::buildPageUrl(
                    $urlGenerator,
                    $paginaActual + 1,
                    $url,
                    $urlParams
                ),
                false
            );
        }

        [$primera, $ultima] = self::ventana($paginaActual, $numeroPaginas);

        $paginas = [];
        for ($i = $primera; $i <= $ultima; $i++) {
            $paginas[] = new PaginacionNumeradaItemDto(
                $i,
                self::buildPageUrl(
                    $urlGenerator,
                    $i,
                    $url,
                    $urlParams
                ),
                $i === $paginaActual
            );
        }

        $dto = new self(
            $paginaAnterior,
            $paginaSiguiente,
            $paginas,
            $elementosTotal->asInt(),
            $elementosTotalFiltrado->asInt(),
            $indiceInicio,
            $indiceFinal
        );

        $dto->paginaActual = $paginaActual;

        return $dto;
    }

    /**
     * La primera y la última de las páginas que enumera `paginas`: como mucho
     * PAGINAS_EN_LA_VENTANA consecutivas, con la actual lo más centrada
     * posible, y pegadas al principio o al final del listado cuando la actual
     * está cerca de uno de los dos extremos (o más allá de la última).
     *
     * @return array{int, int}
     */
    private static function ventana(int $paginaActual, int $numeroPaginas): array
    {
        $primera = max(1, min(
            $paginaActual - intdiv(self::PAGINAS_EN_LA_VENTANA, 2),
            $numeroPaginas - self::PAGINAS_EN_LA_VENTANA + 1
        ));

        return [$primera, min($numeroPaginas, $primera + self::PAGINAS_EN_LA_VENTANA - 1)];
    }

    public static function buildPageUrl(
        UrlGeneratorInterface $urlGenerator,
        int $pagina,
        string $url,
        array $urlParams
    ): string {
        $urlParams['pagina'] = $pagina;

        return $urlGenerator->generate(
            $url,
            $urlParams
        );
    }
}
