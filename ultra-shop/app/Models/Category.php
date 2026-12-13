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
