<?php

namespace App\Infrastructure\Persistence\Doctrine\Repository\Product;

use App\Domain\Exception\Model\Product\ProductNotFound;
use App\Domain\Model\Product\Product;
use App\Domain\ValueObject\Id;
use App\Domain\ValueObject\Quantity;
use App\Domain\ValueObject\Repository\Limit;
use App\Domain\ValueObject\Repository\OrderBy;
use App\Infrastructure\Persistence\Doctrine\ValueObject\NameType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\NoResultException;
use Doctrine\ORM\QueryBuilder;

class ProductReadRepository implements \App\Domain\Repository\Doctrine\Product\ProductReadRepository
{
    private readonly EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public function ofIdOrFail(Id $id): Product
    {
        $qb = $this->entityManager->createQueryBuilder();

        $qb
            ->select('product')
            ->from(Product::class, 'product')
            ->where(
                'product.id = :id'
            )
            ->setParameter('id', $id);

        try {
            return $qb
                ->getQuery()
                ->getSingleResult();
        } catch (NoResultException | NonUniqueResultException $e) {
            throw ProductNotFound::withId($id);
        }
    }

    public function all(array $filters = [], ?Limit $limit = null, ?OrderBy $orderBy = null): array
    {
        $qb = $this->entityManager->createQueryBuilder();

        $qb->select('product')
            ->from(Product::class, 'product');

        $this->applyFilters($qb, $filters);

        if ($limit !== null && $limit->hasLimit()) {
            $qb->setMaxResults($limit->limit());
        }

        if ($limit !== null && $limit->hasOffset()) {
            $qb->setFirstResult($limit->offset());
        }

        if ($orderBy !== null && ! $orderBy->isEmpty()) {
            foreach ($orderBy->fields() as $field) {
                $qb->addOrderBy(
                    sprintf('product.%s', $field->name()),
                    $field->direction()
                );
            }
        } else {
            $qb->addOrderBy('product.updatedOn', 'DESC');
        }

        // Desempate por la clave primaria, que es única: las fechas se guardan
        // con precisión de segundos y los productos creados (o editados) en el
        // mismo segundo empatan. Con LIMIT/OFFSET, MySQL resuelve los empates
        // como le conviene en cada consulta, así que un producto salía en dos
        // páginas del listado y otro en ninguna. Con un orden total cada página
        // es un trozo distinto del mismo listado.
        if ($orderBy === null || ! $orderBy->fieldsContain('id')) {
            $qb->addOrderBy('product.id', 'ASC');
        }

        return $qb->getQuery()->getResult();
    }

    public function countAll(array $filters = []): Quantity
    {
        $qb = $this->entityManager->createQueryBuilder();

        $qb
            ->select('COUNT(product.id)')
            ->from(Product::class, 'product');

        $this->applyFilters($qb, $filters);

        return Quantity::fromInt(
            (int) $qb->getQuery()->getSingleScalarResult()
        );
    }

    /**
     * Escapa los comodines de LIKE (y el propio carácter de escape) para usar
     * el texto como literal en un LIKE ... ESCAPE '!'.
     */
    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * One place for the filters, shared by all() and countAll().
     *
     * all() used to chain them with where(), which replaces the previous
     * condition instead of adding to it (so `name` silently dropped `id`), and
     * countAll() applied a different set (no `id`, `not_id` even when empty).
     * The total in the pagination block could therefore disagree with the rows
     * actually returned.
     */
    private function applyFilters(QueryBuilder $qb, array $filters): void
    {
        if (array_key_exists('id', $filters)) {
            $qb
                ->andWhere('product.id = :id')
                ->setParameter('id', $filters['id']);
        }

        if (array_key_exists('not_id', $filters) && ! empty($filters['not_id'])) {
            $qb
                ->andWhere('product.id != :not_id')
                ->setParameter('not_id', $filters['not_id']);
        }

        if (array_key_exists('name', $filters)) {
            // `name` busca un trozo literal del nombre. `%` y `_` son
            // comodines de LIKE y MySQL usa además `\` como escape por
            // defecto, así que sin escaparlos "100%" casaba con "1000 ...",
            // "a_b" con "axb" y "a\b" con "ab". Se escapan con un carácter
            // sin otro significado y se declara con ESCAPE.
            $qb
                ->andWhere("product.name LIKE :name ESCAPE '!'")
                ->setParameter('name', '%' . self::escapeLike((string) $filters['name']) . '%', NameType::TYPE_NAME);
        }
    }
}
