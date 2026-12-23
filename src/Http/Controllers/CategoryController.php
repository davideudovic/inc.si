<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Cms\ContentRepo;
use App\Core\Database;
use App\Core\Slug;

final class CategoryController extends AdminController
{
    public const SECTION = 'categories';

    public function index(): void
    {
        $this->render('categories/index', ['title' => 'Categories', 'items' => ContentRepo::categories()]);
    }

    public function create(): void
    {
        $this->form(['id' => null, 'name' => '', 'slug' => '', 'url_prefix' => '', 'description' => '',
                     'noindex' => 0, 'in_sitemap' => 1, 'show_date' => 0, 'is_testing' => 0, 'per_page' => null, 'sort_order' => 0]);
    }

    public function edit(int $id): void
    {
        $this->form(ContentRepo::category($id) ?? $this->redirect('categories/', null, 'Category not found.'));
    }

    private function form(array $c): void
    {
        $this->render('categories/form', ['title' => $c['id'] ? 'Edit category' : 'New category', 'item' => $c]);
    }

    public function save(): void
    {
        $this->requireCsrf();
        $db = Database::connection();
        $id = (int) $this->input('id') ?: null;
        $old = $id ? ContentRepo::category($id) : null;
        $name = mb_substr($this->input('name'), 0, 120);
        if ($name === '') {
            $this->redirect($id ? "categories/{$id}/edit/" : 'categories/new/', null, 'Name is required.');
        }
        $slug = Slug::make($this->input('slug') ?: $name);
        $dupe = $db->prepare('SELECT COUNT(*) FROM categories WHERE slug = ? AND id <> ?');
        $dupe->execute([$slug, $id ?? 0]);
        if ($dupe->fetchColumn() > 0) {
            $this->redirect($id ? "categories/{$id}/edit/" : 'categories/new/', null, "Slug “{$slug}” is already used by another category.");
        }
        // Prefix may contain slashes (e.g. "izobrazevalno/vodici").
        $prefix = implode('/', array_filter(array_map([Slug::class, 'make'], explode('/', $this->input('url_prefix')))));

        $testing = isset($_POST['is_testing']); // always noindex and out of the sitemap
        $vals = [$name, $slug, $prefix, $this->input('description'),
                 $testing || isset($_POST['noindex']) ? 1 : 0, !$testing && isset($_POST['in_sitemap']) ? 1 : 0,
                 isset($_POST['show_date']) ? 1 : 0, (int) $testing,
                 ($pp = (int) $this->input('per_page')) > 0 ? min(100, $pp) : null, (int) $this->input('sort_order')];
        if ($id) {
            $db->prepare('UPDATE categories SET name=?, slug=?, url_prefix=?, description=?, noindex=?, in_sitemap=?, show_date=?, is_testing=?, per_page=?, sort_order=? WHERE id=?')
               ->execute([...$vals, $id]);
        } else {
            $db->prepare('INSERT INTO categories (name, slug, url_prefix, description, noindex, in_sitemap, show_date, is_testing, per_page, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)')
               ->execute($vals);
            $id = (int) $db->lastInsertId();
        }

        $msg = 'Category saved.';
        if ($old && $old['url_prefix'] !== $prefix) {
            ContentRepo::rebuildCategoryPaths($id);
            $msg .= ' URLs of its content were updated and 301 redirects created for published items.';
        }
        $this->redirect('categories/', $msg);
    }

    public function delete(int $id): void
    {
        $this->requireCsrf();
        $c = ContentRepo::category($id);
        $count = Database::connection()->prepare('SELECT COUNT(*) FROM content WHERE category_id = ?');
        $count->execute([$id]);
        if ($count->fetchColumn() > 0) {
            $this->redirect('categories/', null, 'This category still has content. Move or delete it first.');
        }
        Database::connection()->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
        $this->redirect('categories/', $c ? "Category “{$c['name']}” deleted." : null);
    }
}
