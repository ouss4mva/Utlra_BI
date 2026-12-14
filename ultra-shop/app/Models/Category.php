<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Catégories sur deux niveaux : familles (parent_id NULL) et sous-catégories.
 * Table : categories.
 */
final class Category extends Model
{
    /**
     * Arbre complet en une requête : familles avec leurs sous-catégories.
     * @return list<array{id:int, name:string, slug:string, children:list<array{id:int, name:string, slug:string}>}>
     */
    public function tree(): array
    {
        $rows = $this->fetchAll('SELECT category_id, parent_id, name, slug FROM categories ORDER BY parent_id IS NOT NULL, name');

        $families = [];
        foreach ($rows as $r) {
            if ($r['parent_id'] === null) {
                $families[(int) $r['category_id']] = ['id' => (int) $r['category_id'], 'name' => (string) $r['name'], 'slug' => (string) $r['slug'], 'children' => []];
            }
        }
        foreach ($rows as $r) {
            $parent = $r['parent_id'] === null ? null : (int) $r['parent_id'];
            if ($parent !== null && isset($families[$parent])) {
                $families[$parent]['children'][] = ['id' => (int) $r['category_id'], 'name' => (string) $r['name'], 'slug' => (string) $r['slug']];
            }
        }
        return array_values($families);
    }

    /**
     * Catégories feuilles (sans sous-catégorie) : les seules où l'on range un produit.
     * @return list<array{id:int, name:string, family:?string}>
     */
    public function leaves(): array
    {
        $rows = $this->fetchAll(
            'SELECT c.category_id, c.name, f.name AS family
               FROM categories c
               LEFT JOIN categories f ON f.category_id = c.parent_id
              WHERE NOT EXISTS (SELECT 1 FROM categories ch WHERE ch.parent_id = c.category_id)
              ORDER BY f.name, c.name'
        );
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['category_id'],
            'name' => (string) $r['name'],
            'family' => $r['family'] === null ? null : (string) $r['family'],
        ], $rows);
    }

    /** La catégorie existe-t-elle et n'a-t-elle aucune sous-catégorie ? */
    public function isLeaf(int $categoryId): bool
    {
        return $this->fetchValue(
            'SELECT 1 FROM categories c
              WHERE c.category_id = :id AND NOT EXISTS (SELECT 1 FROM categories ch WHERE ch.parent_id = c.category_id)',
            ['id' => $categoryId]
        ) !== null;
    }

    /** @return array{id:int, parent_id:?int, name:string, slug:string}|null */
    public function findBySlug(string $slug): ?array
    {
        $r = $this->fetchOne('SELECT category_id, parent_id, name, slug FROM categories WHERE slug = :slug', ['slug' => $slug]);
        return $r === null ? null : [
            'id' => (int) $r['category_id'],
            'parent_id' => $r['parent_id'] === null ? null : (int) $r['parent_id'],
            'name' => (string) $r['name'],
            'slug' => (string) $r['slug'],
        ];
    }
}
