<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PDO;

final class CmsAdminController
{
    private const PAGE_STATUSES = ['draft', 'published', 'scheduled'];
    private const SECTION_TYPES = ['heading', 'text', 'editor', 'image', 'button', 'product_grid', 'category_grid'];
    private const FIELD_TYPES = ['text', 'textarea', 'number', 'url', 'image', 'gallery', 'editor', 'checkbox', 'select', 'repeater'];
    private const REPEATER_FIELD_TYPES = ['text', 'textarea', 'number', 'url', 'image', 'editor', 'checkbox', 'select'];
    private const LAYOUTS = ['default', 'landing', 'editorial'];

    public static function pagesView(): string
    {
        AdminPanelController::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        $db = Database::connection();
        $pages = $db->query('SELECT id, title, slug, status, updated_at FROM pages ORDER BY updated_at DESC LIMIT 200')->fetchAll();
        $templates = self::templates($db);
        $media = self::media($db);
        $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
        $isEditor = (bool)$editId || isset($_GET['new']);
        $page = null;
        $sections = [];
        if ($editId) {
            $query = $db->prepare('SELECT * FROM pages WHERE id = ?');
            $query->execute([$editId]);
            $page = $query->fetch();
            if (!$page) AdminPanelController::fail('Page not found.');
            $query = $db->prepare('SELECT section_type AS type, label, content_json AS content, sort_order AS sortOrder, is_enabled AS enabled FROM page_sections WHERE page_id = ? ORDER BY sort_order, id');
            $query->execute([$editId]);
            foreach ($query->fetchAll() as $section) {
                $section['content'] = json_decode((string)$section['content'], true) ?: [];
                $section['enabled'] = (bool)$section['enabled'];
                $sections[] = $section;
            }
        }
        $page ??= ['id' => '', 'title' => '', 'slug' => '', 'template' => 'default', 'status' => 'draft', 'publish_at' => null, 'featured_image' => '', 'seo_title' => '', 'meta_description' => '', 'canonical_url' => '', 'noindex' => 0, 'content_json' => '{}'];
        $content = json_decode((string)$page['content_json'], true) ?: [];
        $template = self::templateBySlug($db, (string)$page['template']);
        $fields = $template ? (json_decode((string)$template['fields_json'], true) ?: []) : [];
        $fieldValues = is_array($content['fields'] ?? null) ? $content['fields'] : [];
        $templateOptions = self::templateOptions($templates, (string)$page['template']);
        $publishAt = $page['publish_at'] ? date('Y-m-d\TH:i', strtotime($page['publish_at'])) : '';
        $previewPath = $page['slug'] === 'home' ? '/' : '/' . rawurlencode((string)$page['slug']);
        $form = '<section class="panel"><h2>' . ($page['id'] ? 'Edit page' : 'Create page') . '</h2><p class="muted">Published pages open at /slug. Use slug <strong>home</strong> for the storefront homepage.</p><form method="post" action="' . Response::url('/admin/pages/save') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><input type="hidden" name="id" value="' . self::e((string)$page['id']) . '"><div class="form-grid">'
            . AdminPanelController::input('Title', 'title', $page['title'], true)
            . AdminPanelController::input('Slug', 'slug', $page['slug'], true)
            . '<label class="field">Template<select name="template" data-template-select>' . $templateOptions . '</select></label>'
            . AdminPanelController::select('Status', 'status', AdminPanelController::options(self::PAGE_STATUSES, $page['status']))
            . AdminPanelController::input('Publish at', 'publishAt', $publishAt, false, 'datetime-local')
            . self::mediaPicker('Featured image', 'featuredImage', $page['featured_image'] ?? '', $media)
            . AdminPanelController::input('SEO title', 'seoTitle', $page['seo_title'] ?? '')
            . AdminPanelController::input('Meta description', 'metaDescription', $page['meta_description'] ?? '')
            . AdminPanelController::input('Canonical URL', 'canonicalUrl', $page['canonical_url'] ?? '')
            . AdminPanelController::check('noindex', 'Hide from search engines', $page['noindex'])
            . '</div><section class="panel nested"><h3>Custom fields</h3><div data-template-fields data-current-template="' . self::e((string)$page['template']) . '" data-endpoint="' . Response::url('/admin/templates') . '">' . self::customFieldsForm($fields, $fieldValues, $media) . '</div>'
            . '</section><section class="panel nested"><h3>Page sections</h3>' . self::sectionBuilder($sections, $media)
            . '</section><button class="button" type="submit">Save page</button> <a class="button secondary" href="' . Response::url('/admin?view=pages') . '">Cancel</a> ' . ($page['id'] ? '<a class="button secondary" target="_blank" rel="noopener" href="' . self::e(self::frontendUrl() . $previewPath) . '">Preview page</a>' : '') . '</form></section>';
        $rows = '';
        foreach ($pages as $item) {
            $preview = $item['slug'] === 'home' ? '/' : '/' . rawurlencode($item['slug']);
            $actions = '<a href="' . Response::url('/admin?view=pages&edit=' . (int)$item['id']) . '">Edit</a> · <a target="_blank" rel="noopener" href="' . self::e(self::frontendUrl() . $preview) . '">Preview</a> · '
                . ($item['slug'] === 'home'
                    ? '<span class="muted">Protected</span>'
                    : AdminPanelController::deleteForm('/admin/pages/delete', (int)$item['id'], 'Delete page "' . $item['title'] . '"? Its sections will also be deleted.'));
            $rows .= '<tr><td>' . self::e($item['title']) . '<small>/' . self::e($item['slug']) . '</small></td><td>' . self::e($item['status']) . '</td><td>' . self::e($item['updated_at']) . '</td><td>' . $actions . '</td></tr>';
        }
        $table = '<section class="panel list-screen"><div class="panel-heading"><div><h2>Pages</h2><p class="muted">Pages publish at /slug. The home slug maps to the storefront root.</p></div><a class="button" href="' . Response::url('/admin?view=pages&new=1') . '">Add New Page</a></div><div class="table-wrap"><table><thead><tr><th>Title / slug</th><th>Status</th><th>Updated</th><th></th></tr></thead><tbody>' . ($rows ?: '<tr><td class="empty" colspan="4">No pages yet.</td></tr>') . '</tbody></table></div></section>';
        return $isEditor ? $form : $table;
    }

    public static function savePage(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        AdminPanelController::verifyCsrf($request);
        $rawId = (string)($request->body['id'] ?? '');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $title = trim((string)($request->body['title'] ?? ''));
        $slug = AdminPanelController::slug((string)($request->body['slug'] ?? ''), $title);
        $templateSlug = trim((string)($request->body['template'] ?? 'default'));
        $status = (string)($request->body['status'] ?? 'draft');
        if ($rawId !== '' && ($id === false || $id < 1)) AdminPanelController::fail('Invalid page.');
        if ($title === '' || mb_strlen($title) > 220 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
            || !in_array($status, self::PAGE_STATUSES, true)) AdminPanelController::fail('Check page title, slug, and status.');

        $db = Database::connection();
        $template = self::resolveTemplate($db, $templateSlug);
        if ($template === null) AdminPanelController::fail('Choose an active page template.');
        $fields = json_decode((string)$template['fields_json'], true) ?: [];
        $fieldValues = self::validateCustomFields($fields, $request->body['customFields'] ?? []);
        $sections = self::decodeSections((string)($request->body['sections'] ?? '[]'));
        $publishAt = self::publishAt((string)($request->body['publishAt'] ?? ''), $status);
        $duplicate = $db->prepare('SELECT id FROM pages WHERE slug = ? AND id <> ? LIMIT 1');
        $duplicate->execute([$slug, $id ?: 0]);
        if ($duplicate->fetchColumn()) AdminPanelController::fail('That page slug already exists.');

        $values = [
            $title, $slug, $templateSlug, $status, $publishAt,
            self::safeUrlValue($request->body['featuredImage'] ?? '', 1000),
            AdminPanelController::nullableText($request->body['seoTitle'] ?? '', 255),
            AdminPanelController::nullableText($request->body['metaDescription'] ?? '', 320),
            self::safeUrlValue($request->body['canonicalUrl'] ?? '', 1000),
            !empty($request->body['noindex']) ? 1 : 0,
            json_encode(['fields' => $fieldValues], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];
        $db->beginTransaction();
        try {
            if ($id) {
                $exists = $db->prepare('SELECT id FROM pages WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    $db->rollBack();
                    AdminPanelController::fail('Page not found.');
                }
                $query = $db->prepare('UPDATE pages SET title=?, slug=?, template=?, status=?, publish_at=?, featured_image=?, seo_title=?, meta_description=?, canonical_url=?, noindex=?, content_json=? WHERE id=?');
                $query->execute([...$values, $id]);
                $pageId = $id;
                $action = 'page.updated';
            } else {
                $query = $db->prepare('INSERT INTO pages (title, slug, template, status, publish_at, featured_image, seo_title, meta_description, canonical_url, noindex, content_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $query->execute($values);
                $pageId = (int)$db->lastInsertId();
                $action = 'page.created';
            }
            $db->prepare('DELETE FROM page_sections WHERE page_id = ?')->execute([$pageId]);
            $insert = $db->prepare('INSERT INTO page_sections (page_id, section_type, label, content_json, sort_order, is_enabled) VALUES (?, ?, ?, ?, ?, 1)');
            foreach ($sections as $index => $section) {
                $insert->execute([
                    $pageId, $section['type'], $section['label'],
                    json_encode($section['content'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    $index,
                ]);
            }
            AdminPanelController::audit($db, $admin, $action, 'page', $pageId);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        AdminPanelController::flash('Page saved.');
        Response::redirect('/admin?view=pages&edit=' . $pageId);
    }

    public static function deletePage(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        AdminPanelController::verifyCsrf($request);
        $id = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) AdminPanelController::fail('Invalid page.');
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $check = $db->prepare('SELECT slug FROM pages WHERE id = ? FOR UPDATE');
            $check->execute([$id]);
            $slug = $check->fetchColumn();
            if ($slug === false) {
                $db->rollBack();
                AdminPanelController::fail('Page not found.');
            }
            if ($slug === 'home') {
                $db->rollBack();
                AdminPanelController::fail('The storefront home page is protected from deletion.');
            }
            $db->prepare('DELETE FROM pages WHERE id = ?')->execute([$id]);
            AdminPanelController::audit($db, $admin, 'page.deleted', 'page', (int)$id);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        AdminPanelController::flash('Page and its sections deleted.');
        Response::redirect('/admin?view=pages');
    }

    public static function postsView(): string
    {
        AdminPanelController::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        $db = Database::connection();
        $posts = $db->query('SELECT id, title, slug, status, updated_at FROM posts ORDER BY updated_at DESC LIMIT 200')->fetchAll();
        $categories = $db->query('SELECT id, name, slug, image_url FROM post_categories WHERE is_active = 1 ORDER BY name')->fetchAll();
        $categoryList = $db->query('SELECT id, name, slug FROM post_categories ORDER BY name')->fetchAll();
        $templates = self::templates($db);
        $media = self::media($db);
        $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
        $isEditor = (bool)$editId || isset($_GET['new']);
        $editCategoryId = filter_var($_GET['category'] ?? null, FILTER_VALIDATE_INT);
        $postCategory = null;
        if ($editCategoryId) {
            $query = $db->prepare('SELECT * FROM post_categories WHERE id = ?');
            $query->execute([$editCategoryId]);
            $postCategory = $query->fetch();
            if (!$postCategory) AdminPanelController::fail('Post category not found.');
        }
        $postCategory ??= ['id' => '', 'name' => '', 'slug' => '', 'description' => '', 'image_url' => ''];
        $post = null;
        $selectedCategories = [];
        if ($editId) {
            $query = $db->prepare('SELECT * FROM posts WHERE id = ?');
            $query->execute([$editId]);
            $post = $query->fetch();
            if (!$post) AdminPanelController::fail('Post not found.');
            $query = $db->prepare('SELECT category_id FROM post_category_links WHERE post_id = ?');
            $query->execute([$editId]);
            $selectedCategories = array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
        }
        $post ??= ['id' => '', 'title' => '', 'slug' => '', 'template' => 'default', 'excerpt' => '', 'content_json' => '{}', 'featured_image' => '', 'status' => 'draft', 'publish_at' => null, 'seo_title' => '', 'meta_description' => '', 'canonical_url' => '', 'noindex' => 0];
        $content = json_decode((string)$post['content_json'], true) ?: [];
        $template = self::templateBySlug($db, (string)$post['template']);
        $fieldDefs = $template ? (json_decode((string)$template['fields_json'], true) ?: []) : [];
        $fieldValues = is_array($content['fields'] ?? null) ? $content['fields'] : [];
        $sections = is_array($content['sections'] ?? null) ? $content['sections'] : [];
        $templateOptions = self::templateOptions($templates, (string)$post['template']);
        $publishAt = $post['publish_at'] ? date('Y-m-d\TH:i', strtotime($post['publish_at'])) : '';
        $categoryChecks = '';
        foreach ($categories as $category) {
            $checked = in_array((int)$category['id'], $selectedCategories, true) ? ' checked' : '';
            $image = $category['image_url'] ? '<img class="tiny-preview" src="' . self::e(self::mediaPublicUrl($category['image_url'])) . '" alt="">' : '';
            $categoryChecks .= '<label class="check">' . $image . '<input type="checkbox" name="categories[]" value="' . (int)$category['id'] . '"' . $checked . '> ' . self::e($category['name']) . '</label>';
        }
        $previewUrl = self::frontendUrl() . '/blog/' . rawurlencode((string)$post['slug']);
        $form = '<section class="panel"><h2>' . ($post['id'] ? 'Edit post' : 'Create post') . '</h2><form method="post" action="' . Response::url('/admin/posts/save') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><input type="hidden" name="id" value="' . self::e((string)$post['id']) . '"><div class="form-grid">'
            . AdminPanelController::input('Title', 'title', $post['title'], true)
            . AdminPanelController::input('Slug', 'slug', $post['slug'], true)
            . '<label class="field">Custom template<select name="template" data-template-select>' . $templateOptions . '</select></label>'
            . AdminPanelController::select('Status', 'status', AdminPanelController::options(self::PAGE_STATUSES, $post['status']))
            . AdminPanelController::input('Publish at', 'publishAt', $publishAt, false, 'datetime-local')
            . self::mediaPicker('Featured image', 'featuredImage', $post['featured_image'] ?? '', $media)
            . AdminPanelController::input('SEO title', 'seoTitle', $post['seo_title'] ?? '')
            . AdminPanelController::input('Meta description', 'metaDescription', $post['meta_description'] ?? '')
            . AdminPanelController::input('Canonical URL', 'canonicalUrl', $post['canonical_url'] ?? '')
            . AdminPanelController::check('noindex', 'Hide from search engines', $post['noindex'])
            . '</div>' . AdminPanelController::textarea('Excerpt', 'excerpt', $post['excerpt'] ?? '')
            . '<fieldset><legend>Post categories</legend>' . ($categoryChecks ?: '<p class="muted">Create a category below first.</p>') . '</fieldset>'
            . '<section class="panel nested"><h3>Custom fields</h3><div data-template-fields data-current-template="' . self::e((string)$post['template']) . '" data-endpoint="' . Response::url('/admin/templates') . '">' . self::customFieldsForm($fieldDefs, $fieldValues, $media) . '</div></section>'
            . '<section class="panel nested"><h3>Post content</h3>' . self::sectionBuilder($sections, $media) . '</section>'
            . '<button class="button" type="submit">Save post</button> <a class="button secondary" href="' . Response::url('/admin?view=posts') . '">Cancel</a> ' . ($post['id'] ? '<a class="button secondary" target="_blank" rel="noopener" href="' . self::e($previewUrl) . '">Preview post</a>' : '') . '</form></section>';
        $rows = '';
        foreach ($posts as $row) {
            $actions = '<a href="' . Response::url('/admin?view=posts&edit=' . (int)$row['id']) . '">Edit</a> · <a target="_blank" rel="noopener" href="' . self::e(self::frontendUrl() . '/blog/' . rawurlencode($row['slug'])) . '">Preview</a> · '
                . AdminPanelController::deleteForm('/admin/posts/delete', (int)$row['id'], 'Delete post "' . $row['title'] . '"? This action cannot be undone.');
            $rows .= '<tr><td>' . self::e($row['title']) . '<small>/' . self::e($row['slug']) . '</small></td><td>' . self::e($row['status']) . '</td><td>' . self::e($row['updated_at']) . '</td><td>' . $actions . '</td></tr>';
        }
        $list = '<section class="panel list-screen"><div class="panel-heading"><div><h2>Posts</h2><p class="muted">Manage articles, categories, and publishing.</p></div><a class="button" href="' . Response::url('/admin?view=posts&new=1') . '">Add New Post</a></div><div class="table-wrap"><table><thead><tr><th>Title / slug</th><th>Status</th><th>Updated</th><th></th></tr></thead><tbody>' . ($rows ?: '<tr><td class="empty" colspan="4">No posts yet.</td></tr>') . '</tbody></table></div></section>';
        $categoryRows = '';
        foreach ($categoryList as $category) {
            $categoryRows .= '<span class="category-item"><a class="button secondary" href="' . self::e(Response::url('/admin?view=posts&category=' . (int)$category['id'])) . '">Edit</a><span class="tag">' . self::e($category['name']) . ' · ' . self::e($category['slug']) . '</span>'
                . AdminPanelController::deleteForm('/admin/post-categories/delete', (int)$category['id'], 'Delete post category "' . $category['name'] . '"? Posts will remain but lose this category.') . '</span>';
        }
        $categoryForm = '<section class="panel"><h2>' . ($postCategory['id'] ? 'Edit post category' : 'Post categories') . '</h2><form method="post" action="' . Response::url('/admin/post-categories') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><input type="hidden" name="id" value="' . self::e((string)$postCategory['id']) . '"><div class="form-grid">' . AdminPanelController::input('Category name', 'name', $postCategory['name'], true) . AdminPanelController::input('Slug (optional)', 'slug', $postCategory['slug']) . AdminPanelController::input('Description', 'description', $postCategory['description'] ?? '') . self::mediaPicker('Category image', 'image', $postCategory['image_url'] ?? '', $media) . '</div><button class="button" type="submit">' . ($postCategory['id'] ? 'Save post category' : 'Add post category') . '</button>' . ($postCategory['id'] ? ' <a class="button secondary" href="' . Response::url('/admin?view=posts') . '">Cancel</a>' : '') . '</form>' . ($postCategory['id'] ? '' : '<div class="tags">' . ($categoryRows ?: '<span class="muted">No post categories yet.</span>') . '</div>') . '</section>';
        if ($editCategoryId) return $categoryForm;
        return $isEditor ? $form : $list . $categoryForm;
    }

    public static function savePost(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        AdminPanelController::verifyCsrf($request);
        $rawId = (string)($request->body['id'] ?? '');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $title = trim((string)($request->body['title'] ?? ''));
        $slug = AdminPanelController::slug((string)($request->body['slug'] ?? ''), $title);
        $templateSlug = trim((string)($request->body['template'] ?? 'default'));
        $status = (string)($request->body['status'] ?? 'draft');
        if ($rawId !== '' && ($id === false || $id < 1)) AdminPanelController::fail('Invalid post.');
        if ($title === '' || mb_strlen($title) > 220 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
            || !in_array($status, self::PAGE_STATUSES, true)) AdminPanelController::fail('Check post title, slug, and status.');

        $db = Database::connection();
        $template = self::resolveTemplate($db, $templateSlug);
        if ($template === null) AdminPanelController::fail('Choose an active post template.');
        $fieldValues = self::validateCustomFields(json_decode((string)$template['fields_json'], true) ?: [], $request->body['customFields'] ?? []);
        $sections = self::decodeSections((string)($request->body['sections'] ?? '[]'));
        $publishAt = self::publishAt((string)($request->body['publishAt'] ?? ''), $status);
        $duplicate = $db->prepare('SELECT id FROM posts WHERE slug = ? AND id <> ? LIMIT 1');
        $duplicate->execute([$slug, $id ?: 0]);
        if ($duplicate->fetchColumn()) AdminPanelController::fail('That post slug already exists.');
        $categoryIds = self::validatedIds($request->body['categories'] ?? []);
        if ($categoryIds) {
            $marks = implode(',', array_fill(0, count($categoryIds), '?'));
            $check = $db->prepare("SELECT COUNT(*) FROM post_categories WHERE id IN ($marks) AND is_active = 1");
            $check->execute($categoryIds);
            if ((int)$check->fetchColumn() !== count($categoryIds)) AdminPanelController::fail('One or more post categories are invalid.');
        }
        $content = json_encode(['fields' => $fieldValues, 'sections' => $sections], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $values = [
            $title, $slug, $templateSlug,
            AdminPanelController::nullableText($request->body['excerpt'] ?? '', 65000),
            $content,
            self::safeUrlValue($request->body['featuredImage'] ?? '', 1000),
            $status, $publishAt,
            AdminPanelController::nullableText($request->body['seoTitle'] ?? '', 255),
            AdminPanelController::nullableText($request->body['metaDescription'] ?? '', 320),
            self::safeUrlValue($request->body['canonicalUrl'] ?? '', 1000),
            !empty($request->body['noindex']) ? 1 : 0,
        ];
        $db->beginTransaction();
        try {
            if ($id) {
                $exists = $db->prepare('SELECT id FROM posts WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    $db->rollBack();
                    AdminPanelController::fail('Post not found.');
                }
                $query = $db->prepare('UPDATE posts SET title=?, slug=?, template=?, excerpt=?, content_json=?, featured_image=?, status=?, publish_at=?, seo_title=?, meta_description=?, canonical_url=?, noindex=? WHERE id=?');
                $query->execute([...$values, $id]);
                $postId = $id;
                $action = 'post.updated';
            } else {
                $query = $db->prepare('INSERT INTO posts (title, slug, template, excerpt, content_json, featured_image, status, publish_at, seo_title, meta_description, canonical_url, noindex) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $query->execute($values);
                $postId = (int)$db->lastInsertId();
                $action = 'post.created';
            }
            $db->prepare('DELETE FROM post_category_links WHERE post_id = ?')->execute([$postId]);
            $link = $db->prepare('INSERT INTO post_category_links (post_id, category_id) VALUES (?, ?)');
            foreach ($categoryIds as $categoryId) $link->execute([$postId, $categoryId]);
            AdminPanelController::audit($db, $admin, $action, 'post', $postId);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        AdminPanelController::flash('Post saved.');
        Response::redirect('/admin?view=posts&edit=' . $postId);
    }

    public static function deletePost(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        AdminPanelController::verifyCsrf($request);
        $id = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) AdminPanelController::fail('Invalid post.');
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $check = $db->prepare('SELECT id FROM posts WHERE id = ? FOR UPDATE');
            $check->execute([$id]);
            if (!$check->fetchColumn()) {
                $db->rollBack();
                AdminPanelController::fail('Post not found.');
            }
            $db->prepare('DELETE FROM posts WHERE id = ?')->execute([$id]);
            AdminPanelController::audit($db, $admin, 'post.deleted', 'post', (int)$id);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        AdminPanelController::flash('Post deleted.');
        Response::redirect('/admin?view=posts');
    }

    public static function savePostCategory(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $rawId = (string)($request->body['id'] ?? '');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $name = trim((string)($request->body['name'] ?? ''));
        $slug = AdminPanelController::slug((string)($request->body['slug'] ?? ''), $name);
        if (($rawId !== '' && ($id === false || $id < 1)) || $name === '' || mb_strlen($name) > 160 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) AdminPanelController::fail('Enter a category name and valid slug.');
        $db = Database::connection();
        $check = $db->prepare('SELECT id FROM post_categories WHERE slug = ? AND id <> ? LIMIT 1');
        $check->execute([$slug, $id ?: 0]);
        if ($check->fetchColumn()) AdminPanelController::fail('That post category slug already exists.');
        $values = [
            $name, $slug,
            AdminPanelController::nullableText($request->body['description'] ?? '', 65000),
            self::safeUrlValue($request->body['image'] ?? '', 1000),
        ];
        if ($id) {
            $exists = $db->prepare('SELECT id FROM post_categories WHERE id = ?');
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) AdminPanelController::fail('Post category not found.');
            $update = $db->prepare('UPDATE post_categories SET name=?, slug=?, description=?, image_url=? WHERE id=?');
            $update->execute([...$values, $id]);
            AdminPanelController::audit($db, $admin, 'post_category.updated', 'post_category', (int)$id);
            AdminPanelController::flash('Post category saved.');
        } else {
            $insert = $db->prepare('INSERT INTO post_categories (name, slug, description, image_url) VALUES (?, ?, ?, ?)');
            $insert->execute($values);
            AdminPanelController::audit($db, $admin, 'post_category.created', 'post_category', (int)$db->lastInsertId());
            AdminPanelController::flash('Post category added.');
        }
        Response::redirect('/admin?view=posts');
    }

    public static function deletePostCategory(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $id = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) AdminPanelController::fail('Invalid post category.');
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $check = $db->prepare('SELECT id FROM post_categories WHERE id = ? FOR UPDATE');
            $check->execute([$id]);
            if (!$check->fetchColumn()) {
                $db->rollBack();
                AdminPanelController::fail('Post category not found.');
            }
            $db->prepare('DELETE FROM post_categories WHERE id = ?')->execute([$id]);
            AdminPanelController::audit($db, $admin, 'post_category.deleted', 'post_category', (int)$id);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        AdminPanelController::flash('Post category deleted. Posts were kept and detached from this category.');
        Response::redirect('/admin?view=posts');
    }

    public static function templateFieldControls(Request $request, array $params): never
    {
        AdminPanelController::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        $db = Database::connection();
        $template = self::templateBySlug($db, (string)($params['slug'] ?? ''));
        if ($template === null) Response::html('Template not found.', 404);
        $fields = json_decode((string)$template['fields_json'], true) ?: [];
        Response::html(self::customFieldsForm($fields, [], self::media($db)));
    }

    public static function templatesView(): string
    {
        AdminPanelController::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        $db = Database::connection();
        $templates = self::templates($db);
        $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
        $isEditor = (bool)$editId || isset($_GET['new']);
        $template = null;
        if ($editId) {
            $query = $db->prepare('SELECT * FROM page_templates WHERE id = ?');
            $query->execute([$editId]);
            $template = $query->fetch();
            if (!$template) AdminPanelController::fail('Template not found.');
        }
        $template ??= ['id' => '', 'name' => '', 'slug' => '', 'layout_key' => 'default', 'fields_json' => '[]'];
        $fields = json_decode((string)$template['fields_json'], true) ?: [];
        $fieldRows = '';
        foreach (array_values($fields) as $index => $field) $fieldRows .= self::templateFieldRow($index, is_array($field) ? $field : []);
        $templateField = self::templateFieldRow('__FIELD__', []);
        $form = '<section class="panel"><h2>' . ($template['id'] ? 'Edit template' : 'Create custom template') . '</h2><p class="muted">Templates define safe custom fields and choose a built-in Next.js layout. They do not execute HTML or JavaScript.</p><form method="post" action="' . Response::url('/admin/templates/save') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><input type="hidden" name="id" value="' . self::e((string)$template['id']) . '"><div class="form-grid">'
            . AdminPanelController::input('Template name', 'name', $template['name'], true)
            . AdminPanelController::input('Template slug', 'slug', $template['slug'], true)
            . AdminPanelController::select('Layout', 'layout', AdminPanelController::options(self::LAYOUTS, $template['layout_key']))
            . '</div><h3>Custom fields</h3><div class="template-fields" data-template-field-list>' . $fieldRows . '</div><template data-template-field-template>' . $templateField . '</template><button class="button secondary" type="button" data-add-template-field>Add Field</button> <button class="button" type="submit">Save template</button> <a class="button secondary" href="' . Response::url('/admin?view=templates') . '">Cancel</a></form></section>';
        $rows = '';
        foreach ($templates as $row) {
            $fieldCount = count(json_decode((string)$row['fields_json'], true) ?: []);
            $actions = '<a href="' . Response::url('/admin?view=templates&edit=' . (int)$row['id']) . '">Edit</a> · '
                . ((int)$row['usage_count'] > 0
                    ? '<span class="muted">In use (' . (int)$row['usage_count'] . ')</span>'
                    : AdminPanelController::deleteForm('/admin/templates/delete', (int)$row['id'], 'Delete template "' . $row['name'] . '"? This action cannot be undone.'));
            $rows .= '<tr><td>' . self::e($row['name']) . '<small>' . self::e($row['slug']) . '</small></td><td>' . self::e($row['layout_key']) . '</td><td>' . $fieldCount . '</td><td>' . $actions . '</td></tr>';
        }
        $list = '<section class="panel list-screen"><div class="panel-heading"><div><h2>Custom templates</h2><p class="muted">Create reusable page/post fields and layouts.</p></div><a class="button" href="' . Response::url('/admin?view=templates&new=1') . '">Add New Template</a></div><div class="table-wrap"><table><thead><tr><th>Name / slug</th><th>Layout</th><th>Fields</th><th></th></tr></thead><tbody>' . ($rows ?: '<tr><td class="empty" colspan="4">No custom templates yet.</td></tr>') . '</tbody></table></div></section>';
        return $isEditor ? $form : $list;
    }

    public static function deleteTemplate(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $id = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) AdminPanelController::fail('Invalid template.');
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $check = $db->prepare('SELECT slug FROM page_templates WHERE id = ? FOR UPDATE');
            $check->execute([$id]);
            $slug = $check->fetchColumn();
            if ($slug === false) {
                $db->rollBack();
                AdminPanelController::fail('Template not found.');
            }
            $usage = $db->prepare('SELECT (SELECT COUNT(*) FROM pages WHERE template = ?) + (SELECT COUNT(*) FROM posts WHERE template = ?)');
            $usage->execute([$slug, $slug]);
            if ((int)$usage->fetchColumn() > 0) {
                $db->rollBack();
                AdminPanelController::fail('This template is assigned to pages or posts. Reassign them before deleting it.');
            }
            $db->prepare('DELETE FROM page_templates WHERE id = ?')->execute([$id]);
            AdminPanelController::audit($db, $admin, 'template.deleted', 'page_template', (int)$id);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        AdminPanelController::flash('Template deleted.');
        Response::redirect('/admin?view=templates');
    }

    public static function styles(): string
    {
        return '.nested{background:#fdfbfa}.section-item,.template-field-row{border:1px solid var(--line);border-radius:10px;padding:14px;margin:12px 0}.section-item header{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}.section-item [hidden],[data-section-builder] [hidden]{display:none!important}.image-preview{display:block;max-width:180px;max-height:140px;object-fit:contain;margin-top:8px;border-radius:8px}.tiny-preview{width:26px;height:26px;object-fit:cover;border-radius:4px;vertical-align:middle}.danger{background:#922}.template-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.template-field-row .field{margin:4px 0}.appearance-preview{display:flex;flex-wrap:wrap;gap:10px;margin:18px 0}.appearance-preview span{padding:14px 18px;border-radius:8px;font-weight:700}@media(max-width:640px){.template-fields{grid-template-columns:1fr}}';
    }

    public static function wpStyles(): string
    {
        return <<<'CSS'
:root{--wine:#2271b1;--orange:#dba617;--ink:#1d2327;--muted:#646970;--line:#c3c4c7;--paper:#fff;--wash:#f0f0f1}
body{background:var(--wash);color:var(--ink);font:13px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.sidebar{width:232px;background:#1d2327;border:0;padding:16px 0;color:#f0f0f1}
.brand{padding:8px 18px 24px}.brand strong{color:#f0f0f1;font:600 16px/1.3 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.brand small{color:#a7aaad;font-size:10px;letter-spacing:.08em}.brand-mark{width:34px;height:34px;border-radius:4px;background:#2271b1;font:700 19px Georgia,serif}
.sidebar nav{gap:2px}.sidebar nav:before{content:"STORE MENU";padding:10px 18px 5px;color:#a7aaad;font-size:10px;font-weight:700;letter-spacing:.1em}
.nav-link{padding:9px 18px;border-radius:0;color:#c3c4c7;font-size:13px;font-weight:400;border-left:3px solid transparent}
.nav-link:hover{background:#2c3338;color:#72aee6}.nav-link.active{background:#2271b1;color:white;border-left-color:#72aee6}
.sidebar-bottom{margin: auto 12px 0;padding:14px 4px 0;border-color:#3c434a}.avatar{background:#3c434a;color:white}
.admin-name strong{color:#f0f0f1}.admin-name small{color:#a7aaad}.logout{color:#c3c4c7}
.main{margin-left:232px;width:calc(100% - 232px);max-width:1600px;padding:30px 34px 60px}
.topbar{margin:-30px -34px 26px;padding:15px 34px;background:#fff;border-bottom:1px solid #c3c4c7}
.topbar h1{margin:4px 0;color:#1d2327;font:600 23px/1.3 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.eyebrow{color:#646970;font-size:10px;letter-spacing:.08em}.store-link{color:#2271b1;font-size:13px}
.panel,.metric{border:1px solid #c3c4c7;border-radius:3px;box-shadow:0 1px 1px rgba(0,0,0,.03)}
.panel{padding:20px;margin-bottom:20px}.panel h2{color:#1d2327;font:600 17px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.panel h3{margin:0 0 12px;color:#1d2327;font-size:14px}.metric{padding:18px}.metric strong{color:#1d2327;font:600 28px -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.field{color:#1d2327;font-size:13px;font-weight:500}.field input,.field select,.field textarea{border:1px solid #8c8f94;border-radius:3px;padding:7px 9px;font:13px -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
.field input:focus,.field select:focus,.field textarea:focus{border-color:#2271b1;box-shadow:0 0 0 1px #2271b1;outline:1px solid transparent}
.field input[type=color]{height:38px;padding:3px;max-width:100px}.field textarea{font-family:ui-monospace,SFMono-Regular,Consolas,monospace}
.button{border:1px solid #2271b1;border-radius:3px;background:#2271b1;padding:6px 12px;font-size:13px;font-weight:500}
.button:hover{background:#135e96}.button.secondary{border-color:#2271b1;background:#f6f7f7;color:#2271b1}.button.danger{border-color:#b32d2e;background:#b32d2e}
.table-wrap{border:1px solid #c3c4c7}table{background:#fff}th{background:#f6f7f7;color:#50575e;font-size:12px;letter-spacing:0;font-weight:600}
td,th{padding:10px 12px;border-bottom:1px solid #c3c4c7;font-size:13px}tbody tr:nth-child(even){background:#f6f7f7}tbody tr:hover{background:#f0f6fc}
td a{color:#2271b1;font-weight:500;text-decoration:none}td a:hover{color:#135e96;text-decoration:underline}
.panel-heading{margin-bottom:16px}.panel-heading h2{margin-bottom:4px}.panel-heading .muted{margin:0}
.muted{color:#646970;font-size:12px}.notice{border-radius:3px;border-left:4px solid #00a32a}.notice.error{border-left-color:#d63638}
.tag{border-radius:3px;background:#f0f0f1;color:#2c3338}.nested{background:#f6f7f7}
.section-item,.template-field-row{border:1px solid #c3c4c7;border-radius:3px;background:#fff}
.section-item header strong{font-size:13px}.template-fields{grid-template-columns:1fr}
.check{font-size:13px}.field.full textarea{min-height:110px}
[hidden]{display:none!important}
.acf-field-head{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));align-items:end;gap:12px}
.acf-field-head>strong{grid-column:1/-1;color:#50575e;font-size:12px}
.acf-subfield-heading,.acf-repeater-header,.acf-repeater-row-heading{display:flex;align-items:center;justify-content:space-between;gap:12px}
.acf-subfield-heading{margin:12px 0}.acf-subfield-row{display:grid;grid-template-columns:1fr 1fr 1fr auto;align-items:end;gap:10px;padding:10px 0;border-top:1px solid #dcdcde}
.acf-repeater{border:1px solid #c3c4c7;background:#f6f7f7;padding:14px;margin:12px 0}
.acf-repeater-header{margin-bottom:12px}.acf-repeater-row{background:#fff;border:1px solid #c3c4c7;padding:12px;margin:10px 0}
.acf-repeater-row-heading{font-size:12px;color:#50575e}.gallery-preview{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
.gallery-preview img{width:90px;height:90px;object-fit:cover;border:1px solid #c3c4c7;border-radius:3px}
.rich-editor{border:1px solid #c3c4c7;padding:12px;background:#fff}.rich-editor>span{font-weight:600}
.editor-toolbar{display:flex;gap:6px;padding:8px 0}.editor-toolbar .button{padding:4px 10px}
.rich-editor textarea{min-height:180px}.list-screen .panel-heading{padding-bottom:12px;border-bottom:1px solid #dcdcde}
.metric-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.dashboard-columns{display:grid;grid-template-columns:minmax(260px,.8fr) minmax(0,1.7fr);gap:18px}
.quick-actions{display:flex;flex-wrap:wrap;gap:8px}
.menu-items{display:grid;gap:10px;margin:16px 0}
.menu-item-row{padding:12px;border:1px solid #c3c4c7;background:#fff}
.menu-item-row.is-subitem{margin-left:28px;border-left:4px solid #2271b1}
.seo-panel{margin:16px 0;border:1px solid #c3c4c7;background:#f6f7f7;padding:12px}
.seo-panel summary{cursor:pointer;color:#2271b1;font-weight:600}
.category-item{display:flex;align-items:center;gap:8px}.category-item form{margin:0}
@media(max-width:900px){.sidebar{width:205px}.main{margin-left:205px;width:calc(100% - 205px);padding:24px 20px}.topbar{margin:-24px -20px 20px;padding:14px 20px}}
@media(max-width:900px){.dashboard-columns{grid-template-columns:1fr}}
@media(max-width:640px){.sidebar{width:100%;padding:10px}.brand{padding:0 4px 10px}.sidebar nav:before{display:none}.nav-link{padding:8px 10px;border-left:0;border-bottom:2px solid transparent}.nav-link.active{border-bottom-color:#72aee6}.main{margin:0;padding:18px 12px;width:100%}.topbar{margin:-18px -12px 18px;padding:12px}.topbar h1{font-size:20px}.panel{padding:14px}.panel-heading{align-items:flex-start}.acf-field-head,.acf-subfield-row{grid-template-columns:1fr}.acf-repeater-header{align-items:flex-start}.list-screen .panel-heading{flex-direction:column}.metric-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
CSS;
    }

    public static function storefrontUrl(): string
    {
        return self::frontendUrl();
    }

    public static function appearanceView(): string
    {
        AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $query = $db->prepare('SELECT setting_value FROM website_settings WHERE setting_key = ? LIMIT 1');
        $query->execute(['appearance']);
        $settings = json_decode((string)($query->fetchColumn() ?: '{}'), true) ?: [];
        $defaults = ['primary' => '#ec741b', 'accent' => '#e8c34a', 'background' => '#fcf8f5', 'foreground' => '#281515'];
        foreach ($defaults as $key => $default) {
            $value = (string)($settings[$key] ?? '');
            $defaults[$key] = preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : $default;
        }
        return '<section class="panel"><h2>Store appearance</h2><p class="muted">Choose brand colors used by the storefront. Values are validated color tokens; custom CSS and JavaScript are not executed.</p><form method="post" action="' . Response::url('/admin/appearance') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><div class="form-grid">'
            . AdminPanelController::input('Primary color', 'primary', $defaults['primary'], true, 'color')
            . AdminPanelController::input('Accent color', 'accent', $defaults['accent'], true, 'color')
            . AdminPanelController::input('Page background', 'background', $defaults['background'], true, 'color')
            . AdminPanelController::input('Main text color', 'foreground', $defaults['foreground'], true, 'color')
            . '</div><div class="appearance-preview"><span style="background:' . self::e($defaults['primary']) . ';color:#fff">Primary</span><span style="background:' . self::e($defaults['accent']) . ';color:#201910">Accent</span><span style="background:' . self::e($defaults['background']) . ';color:' . self::e($defaults['foreground']) . '">Page sample</span></div><button class="button" type="submit">Save appearance</button></form></section>';
    }

    public static function saveAppearance(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $appearance = [];
        foreach (['primary', 'accent', 'background', 'foreground'] as $key) {
            $value = strtolower(trim((string)($request->body[$key] ?? '')));
            if (!preg_match('/^#[0-9a-f]{6}$/', $value)) AdminPanelController::fail('Choose a valid six-digit hex color for every appearance field.');
            $appearance[$key] = $value;
        }
        $db = Database::connection();
        $query = $db->prepare('INSERT INTO website_settings (setting_key, setting_value, is_public) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_public = 1');
        $query->execute(['appearance', json_encode($appearance, JSON_THROW_ON_ERROR)]);
        AdminPanelController::audit($db, $admin, 'appearance.updated', 'website_settings', null);
        AdminPanelController::flash('Store appearance saved.');
        Response::redirect('/admin?view=appearance');
    }

    public static function saveTemplate(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $rawId = (string)($request->body['id'] ?? '');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $name = trim((string)($request->body['name'] ?? ''));
        $slug = AdminPanelController::slug((string)($request->body['slug'] ?? ''), $name);
        $layout = (string)($request->body['layout'] ?? 'default');
        if ($rawId !== '' && ($id === false || $id < 1)) AdminPanelController::fail('Invalid template.');
        if ($name === '' || mb_strlen($name) > 160 || mb_strlen($slug) > 190 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
            || in_array($slug, self::LAYOUTS, true) || !in_array($layout, self::LAYOUTS, true)) AdminPanelController::fail('Check template name, slug, and layout. Template slugs cannot use reserved layout names.');
        $fields = [];
        $seen = [];
        foreach (is_array($request->body['fields'] ?? null) ? $request->body['fields'] : [] as $field) {
            if (!is_array($field)) continue;
            $key = trim((string)($field['key'] ?? ''));
            $label = trim((string)($field['label'] ?? ''));
            if ($key === '' && $label === '') continue;
            $type = (string)($field['type'] ?? 'text');
            if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) || $label === '' || mb_strlen($label) > 120 || !in_array($type, self::FIELD_TYPES, true) || isset($seen[$key])) {
                AdminPanelController::fail('Each custom field needs a unique key, label, and supported type.');
            }
            $seen[$key] = true;
            $definition = ['key' => $key, 'label' => $label, 'type' => $type, 'required' => !empty($field['required'])];
            if ($type === 'select') {
                $options = array_values(array_filter(array_map('trim', explode(',', (string)($field['options'] ?? '')))));
                if (!$options || count($options) > 50) AdminPanelController::fail('Select fields need 1 to 50 comma-separated options.');
                $definition['options'] = array_map(static fn(string $option): string => mb_substr($option, 0, 120), $options);
            }
            if ($type === 'repeater') {
                $subfields = [];
                $subfieldKeys = [];
                foreach (is_array($field['subfields'] ?? null) ? $field['subfields'] : [] as $subfield) {
                    if (!is_array($subfield)) continue;
                    $subKey = trim((string)($subfield['key'] ?? ''));
                    $subLabel = trim((string)($subfield['label'] ?? ''));
                    if ($subKey === '' && $subLabel === '') continue;
                    $subType = (string)($subfield['type'] ?? 'text');
                    if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $subKey) || $subLabel === '' || mb_strlen($subLabel) > 120
                        || !in_array($subType, self::REPEATER_FIELD_TYPES, true) || isset($subfieldKeys[$subKey])) {
                        AdminPanelController::fail('Each repeater subfield needs a unique key, label, and supported type.');
                    }
                    $subfieldKeys[$subKey] = true;
                    $subDefinition = ['key' => $subKey, 'label' => $subLabel, 'type' => $subType, 'required' => !empty($subfield['required'])];
                    if ($subType === 'select') {
                        $subOptions = array_values(array_filter(array_map('trim', explode(',', (string)($subfield['options'] ?? '')))));
                        if (!$subOptions || count($subOptions) > 50) AdminPanelController::fail('Repeater select subfields need 1 to 50 comma-separated options.');
                        $subDefinition['options'] = array_map(static fn(string $option): string => mb_substr($option, 0, 120), $subOptions);
                    }
                    $subfields[] = $subDefinition;
                    if (count($subfields) > 8) AdminPanelController::fail('A repeater can have at most 8 subfields.');
                }
                if (!$subfields) AdminPanelController::fail('Add at least one subfield to each repeater.');
                $definition['subfields'] = $subfields;
            }
            $fields[] = $definition;
            if (count($fields) > 20) AdminPanelController::fail('A template can have at most 20 custom fields.');
        }
        $db = Database::connection();
        $duplicate = $db->prepare('SELECT id FROM page_templates WHERE slug = ? AND id <> ? LIMIT 1');
        $duplicate->execute([$slug, $id ?: 0]);
        if ($duplicate->fetchColumn()) AdminPanelController::fail('That template slug already exists.');
        $json = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if ($id) {
            $current = $db->prepare('SELECT slug FROM page_templates WHERE id = ?');
            $current->execute([$id]);
            $oldSlug = $current->fetchColumn();
            if ($oldSlug === false) AdminPanelController::fail('Template not found.');
            $db->beginTransaction();
            try {
                $query = $db->prepare('UPDATE page_templates SET name=?, slug=?, layout_key=?, fields_json=? WHERE id=?');
                $query->execute([$name, $slug, $layout, $json, $id]);
                if ($oldSlug !== $slug) {
                    $db->prepare('UPDATE pages SET template = ? WHERE template = ?')->execute([$slug, $oldSlug]);
                    $db->prepare('UPDATE posts SET template = ? WHERE template = ?')->execute([$slug, $oldSlug]);
                }
                AdminPanelController::audit($db, $admin, 'template.updated', 'page_template', $id);
                $db->commit();
            } catch (\Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
            $templateId = $id;
        } else {
            $query = $db->prepare('INSERT INTO page_templates (name, slug, layout_key, fields_json) VALUES (?, ?, ?, ?)');
            $query->execute([$name, $slug, $layout, $json]);
            $templateId = (int)$db->lastInsertId();
            AdminPanelController::audit($db, $admin, 'template.created', 'page_template', $templateId);
        }
        AdminPanelController::flash('Template saved. Select it from a page or post editor.');
        Response::redirect('/admin?view=templates&edit=' . $templateId);
    }

    private static function customFieldsForm(array $definitions, array $values, array $media): string
    {
        $html = '';
        foreach ($definitions as $field) {
            if (!is_array($field)) continue;
            $key = (string)($field['key'] ?? '');
            $label = (string)($field['label'] ?? $key);
            $type = (string)($field['type'] ?? 'text');
            $name = 'customFields[' . $key . ']';
            $value = $values[$key] ?? '';
            $required = !empty($field['required']);
            if ($type === 'checkbox') {
                $html .= AdminPanelController::check($name, $label, $value);
            } elseif ($type === 'textarea') {
                $html .= AdminPanelController::textarea($label . ($required ? ' *' : ''), $name, (string)$value);
            } elseif ($type === 'editor') {
                $html .= self::richEditor($label . ($required ? ' *' : ''), $name, (string)$value);
            } elseif ($type === 'gallery') {
                $html .= self::galleryField($label . ($required ? ' *' : ''), $name, $value, $media);
            } elseif ($type === 'repeater') {
                $html .= self::repeaterField($label . ($required ? ' *' : ''), $name, $field['subfields'] ?? [], is_array($value) ? $value : [], $media);
            } elseif ($type === 'select') {
                $html .= AdminPanelController::select($label . ($required ? ' *' : ''), $name, AdminPanelController::options($field['options'] ?? [], (string)$value));
            } elseif ($type === 'image') {
                $html .= self::mediaPicker($label . ($required ? ' *' : ''), $name, $value, $media);
            } else {
                $inputType = $type === 'number' ? 'number' : ($type === 'url' ? 'url' : 'text');
                $attributes = $type === 'number' ? 'step="any"' : '';
                $html .= AdminPanelController::input($label . ($required ? ' *' : ''), $name, $value, $required, $inputType, $attributes);
            }
        }
        return $html ?: '<p class="muted">This template has no custom fields.</p>';
    }

    private static function richEditor(string $label, string $name, string $value): string
    {
        return '<div class="field full rich-editor" data-rich-editor><span>' . self::e($label) . '</span><div class="editor-toolbar" role="toolbar" aria-label="Text formatting">'
            . '<button type="button" class="button secondary" data-rich-format="bold"><strong>B</strong></button>'
            . '<button type="button" class="button secondary" data-rich-format="italic"><em>I</em></button>'
            . '<button type="button" class="button secondary" data-rich-format="link">Insert link</button>'
            . '</div><textarea name="' . self::e($name) . '" rows="8" data-rich-textarea>' . self::e($value) . '</textarea><small class="muted">Safe formatting: **bold**, *italic*, and [link text](https://...). HTML is treated as text.</small></div>';
    }

    private static function galleryField(string $label, string $name, mixed $value, array $media): string
    {
        $selected = is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
        $options = '';
        foreach ($media as $item) {
            $url = self::mediaPublicUrl((string)$item['storage_path']);
            $title = (string)($item['title'] ?: $item['original_name']);
            $options .= '<option value="' . self::e($url) . '"' . (in_array($url, $selected, true) ? ' selected' : '') . '>' . self::e($title) . '</option>';
        }
        $preview = '';
        foreach ($selected as $url) $preview .= '<img src="' . self::e($url) . '" alt="" loading="lazy">';
        return '<label class="field full gallery-field">' . self::e($label) . '<select name="' . self::e($name) . '[]" multiple size="6" data-gallery-picker>' . $options . '</select><small class="muted">Use Ctrl or Command to select multiple media items.</small><div class="gallery-preview" data-gallery-preview>' . $preview . '</div></label>';
    }

    private static function repeaterField(string $label, string $name, mixed $definitions, array $values, array $media): string
    {
        $definitions = is_array($definitions) ? $definitions : [];
        $rows = '';
        foreach (array_values($values) as $index => $row) {
            if (is_array($row)) $rows .= self::repeaterRow($name, $index, $definitions, $row, $media);
        }
        $template = self::repeaterRow($name, '__ROW__', $definitions, [], $media);
        return '<section class="acf-repeater" data-repeater><header class="acf-repeater-header"><strong>' . self::e($label) . '</strong><button class="button secondary" type="button" data-add-repeater>Add Row</button></header>'
            . '<div data-repeater-list>' . $rows . '</div><template data-repeater-template>' . $template . '</template></section>';
    }

    private static function repeaterRow(string $name, int|string $index, array $definitions, array $values, array $media): string
    {
        $controls = '';
        foreach ($definitions as $field) {
            if (!is_array($field)) continue;
            $key = (string)($field['key'] ?? '');
            $subName = $name . '[' . $index . '][' . $key . ']';
            $controls .= self::repeaterSubfieldControl($field, $subName, $values[$key] ?? '', $media);
        }
        return '<article class="acf-repeater-row" data-repeater-row><div class="acf-repeater-row-heading"><strong>Repeater row</strong><button class="button secondary" type="button" data-remove-repeater>Remove row</button></div><div class="form-grid">' . $controls . '</div></article>';
    }

    private static function repeaterSubfieldControl(array $field, string $name, mixed $value, array $media): string
    {
        $label = (string)($field['label'] ?? $field['key'] ?? '');
        $required = !empty($field['required']);
        $type = (string)($field['type'] ?? 'text');
        if ($type === 'checkbox') return AdminPanelController::check($name, $label, $value);
        if ($type === 'textarea') return AdminPanelController::textarea($label . ($required ? ' *' : ''), $name, (string)$value);
        if ($type === 'editor') return self::richEditor($label . ($required ? ' *' : ''), $name, (string)$value);
        if ($type === 'select') return AdminPanelController::select($label . ($required ? ' *' : ''), $name, AdminPanelController::options($field['options'] ?? [], (string)$value));
        if ($type === 'image') return self::mediaPicker($label . ($required ? ' *' : ''), $name, $value, $media);
        $inputType = $type === 'number' ? 'number' : ($type === 'url' ? 'url' : 'text');
        return AdminPanelController::input($label . ($required ? ' *' : ''), $name, $value, $required, $inputType, $type === 'number' ? 'step="any"' : '');
    }

    private static function sectionBuilder(array $sections, array $media): string
    {
        $rows = '';
        foreach (array_values($sections) as $index => $section) $rows .= self::sectionRow(is_array($section) ? $section : [], $media);
        $templateRow = self::sectionRow([], $media);
        return '<div data-section-builder><div class="section-list" data-section-list>' . $rows . '</div><template data-section-template>' . $templateRow . '</template><button class="button secondary" type="button" data-add-section>Add content block</button><textarea hidden name="sections" data-sections-json>' . self::e(json_encode($sections, JSON_UNESCAPED_UNICODE) ?: '[]') . '</textarea><p class="muted">Text is rendered as text, not executable HTML. Links and image URLs must be safe URLs.</p></div>';
    }

    private static function sectionRow(array $section, array $media): string
    {
        $type = (string)($section['type'] ?? 'text');
        $content = is_array($section['content'] ?? null) ? $section['content'] : [];
        $typeOptions = AdminPanelController::options(self::SECTION_TYPES, in_array($type, self::SECTION_TYPES, true) ? $type : 'text');
        $url = self::e((string)($content['url'] ?? ''));
        $mediaOptions = self::mediaOptions($media, (string)($content['url'] ?? ''));
        $level = AdminPanelController::options(['2', '3', '4'], (string)($content['level'] ?? '2'));
        return '<article class="section-item" data-section-item><header><strong>Content block</strong><button class="button danger" type="button" data-remove-section>Remove</button></header><div class="form-grid">'
            . '<label class="field">Block type<select name="sectionType" data-section-type>' . $typeOptions . '</select></label>'
            . self::dataInput('Block label', 'label', (string)($section['label'] ?? ''), '', true)
            . '<input type="hidden" data-section-sort value="0">'
            . self::dataTextarea('Heading or rich text content', 'text', (string)($content['text'] ?? ''), 'heading text editor')
            . '<label class="field" data-field-wrap data-for-types="heading">Heading level<select data-content-key="level" data-for-types="heading">' . $level . '</select></label>'
            . self::dataInput('Button label', 'label', (string)($content['label'] ?? ''), 'button')
            . self::dataInput('Button destination URL', 'url', $url, 'button', false, 'url')
            . self::dataInput('Image URL', 'url', $url, 'image', false, 'url')
            . '<label class="field" data-field-wrap data-for-types="image"><span>Choose from Media library</span><select data-media-picker data-content-key="url" data-for-types="image"><option value="">Select uploaded image</option>' . $mediaOptions . '</select></label>'
            . self::dataInput('Image alt text', 'alt', (string)($content['alt'] ?? ''), 'image')
            . self::dataInput('Image caption', 'caption', (string)($content['caption'] ?? ''), 'image')
            . self::dataInput('Products to show (1-12)', 'perPage', (string)($content['perPage'] ?? '4'), 'product_grid', false, 'number')
            . '<img class="image-preview" data-image-preview alt="Selected block image" hidden>'
            . '</div></article>';
    }

    private static function dataInput(string $label, string $key, string $value, string $types, bool $isLabel = false, string $type = 'text'): string
    {
        $data = $isLabel ? ' data-section-label' : ' data-content-key="' . self::e($key) . '" data-for-types="' . self::e($types) . '"';
        $wrap = $isLabel ? '' : ' data-field-wrap';
        return '<label class="field"' . $wrap . '>' . self::e($label) . '<input type="' . self::e($type) . '"' . $data . ' value="' . self::e($value) . '"></label>';
    }

    private static function dataTextarea(string $label, string $key, string $value, string $types): string
    {
        return '<label class="field full" data-field-wrap>' . self::e($label) . '<textarea data-content-key="' . self::e($key) . '" data-for-types="' . self::e($types) . '" rows="4">' . self::e($value) . '</textarea></label>';
    }

    public static function mediaPicker(string $label, string $name, mixed $value, array $media): string
    {
        $inputId = 'media_' . bin2hex(random_bytes(5));
        $current = (string)$value;
        $preview = $current !== '' ? '<img class="image-preview" id="' . $inputId . '_preview" src="' . self::e(self::mediaPublicUrl($current)) . '" alt="Selected image">' : '<img class="image-preview" id="' . $inputId . '_preview" alt="Selected image" hidden>';
        return '<label class="field">' . self::e($label) . '<input id="' . $inputId . '" name="' . self::e($name) . '" value="' . self::e($current) . '" placeholder="Choose an image or paste a URL"><select data-media-picker data-target="#' . $inputId . '" data-preview="#' . $inputId . '_preview"><option value="">Browse uploaded images…</option>' . self::mediaOptions($media, $current) . '</select>' . $preview . '</label>';
    }

    private static function mediaOptions(array $media, string $selected): string
    {
        $html = '';
        foreach ($media as $item) {
            $url = self::mediaPublicUrl((string)$item['storage_path']);
            $label = (string)($item['title'] ?: $item['original_name']);
            $html .= '<option value="' . self::e($url) . '"' . ($selected === $url ? ' selected' : '') . '>' . self::e($label) . '</option>';
        }
        return $html;
    }

    private static function mediaPublicUrl(string $path): string
    {
        if (preg_match('#^https?://#i', $path)) return $path;
        if (str_starts_with($path, '/images/')) return rtrim(self::frontendUrl(), '/') . $path;
        $base = rtrim((string)(getenv('APP_URL') ?: ''), '/');
        if ($base === '') return Response::url($path);
        return $base . '/' . ltrim($path, '/');
    }

    private static function media(PDO $db): array
    {
        return $db->query("SELECT storage_path, original_name, title FROM media WHERE mime_type LIKE 'image/%' ORDER BY created_at DESC LIMIT 500")->fetchAll();
    }

    private static function templates(PDO $db): array
    {
        return $db->query('SELECT t.id, t.name, t.slug, t.layout_key, t.fields_json, (SELECT COUNT(*) FROM pages WHERE template = t.slug) + (SELECT COUNT(*) FROM posts WHERE template = t.slug) AS usage_count FROM page_templates t WHERE t.is_active = 1 ORDER BY t.name')->fetchAll();
    }

    private static function templateBySlug(PDO $db, string $slug): ?array
    {
        if (in_array($slug, self::LAYOUTS, true)) return ['slug' => $slug, 'layout_key' => $slug, 'fields_json' => '[]'];
        $query = $db->prepare('SELECT slug, layout_key, fields_json FROM page_templates WHERE slug = ? AND is_active = 1 LIMIT 1');
        $query->execute([$slug]);
        $template = $query->fetch();
        return $template ?: null;
    }

    private static function resolveTemplate(PDO $db, string $slug): ?array
    {
        return self::templateBySlug($db, $slug);
    }

    private static function templateOptions(array $templates, string $selected): string
    {
        $options = [
            '<option value="default"' . ($selected === 'default' ? ' selected' : '') . '>Default layout</option>',
            '<option value="landing"' . ($selected === 'landing' ? ' selected' : '') . '>Landing layout</option>',
            '<option value="editorial"' . ($selected === 'editorial' ? ' selected' : '') . '>Editorial layout</option>',
        ];
        foreach ($templates as $template) {
            $options[] = '<option value="' . self::e($template['slug']) . '"' . ($selected === $template['slug'] ? ' selected' : '') . '>' . self::e($template['name']) . '</option>';
        }
        return implode('', $options);
    }

    private static function fieldTypeOptions(string $selected, bool $isRepeater = false): string
    {
        $html = '';
        $types = $isRepeater ? self::REPEATER_FIELD_TYPES : self::FIELD_TYPES;
        $labels = ['textarea' => 'Text Area', 'editor' => 'Rich Text Editor', 'gallery' => 'Gallery', 'repeater' => 'Repeater'];
        foreach ($types as $type) $html .= '<option value="' . $type . '"' . ($selected === $type ? ' selected' : '') . '>' . self::e($labels[$type] ?? ucfirst($type)) . '</option>';
        return $html;
    }

    private static function templateFieldRow(int|string $index, array $field): string
    {
        $type = (string)($field['type'] ?? 'text');
        $subfields = is_array($field['subfields'] ?? null) ? $field['subfields'] : [];
        $subfieldRows = '';
        foreach (array_values($subfields) as $subIndex => $subfield) $subfieldRows .= self::templateSubfieldRow($index, $subIndex, $subfield);
        $subfieldTemplate = self::templateSubfieldRow($index, '__ROW__', []);
        $options = implode(', ', is_array($field['options'] ?? null) ? $field['options'] : []);
        $optionsHidden = $type === 'select' ? '' : ' hidden';
        $repeaterHidden = $type === 'repeater' ? '' : ' hidden';
        return '<article class="template-field-row" data-template-field><div class="acf-field-head"><strong>Field</strong><button class="button secondary" type="button" data-remove-template-field>Remove Field</button><label class="field">Field key<input name="fields[' . $index . '][key]" value="' . self::e((string)($field['key'] ?? '')) . '" placeholder="hero_title"></label>'
            . '<label class="field">Field label<input name="fields[' . $index . '][label]" value="' . self::e((string)($field['label'] ?? '')) . '" placeholder="Hero title"></label>'
            . '<label class="field">Field type<select name="fields[' . $index . '][type]" data-template-type>' . self::fieldTypeOptions($type) . '</select></label>'
            . '<label class="check"><input type="checkbox" name="fields[' . $index . '][required]" value="1"' . (!empty($field['required']) ? ' checked' : '') . '> Required</label></div>'
            . '<label class="field" data-field-types="select"' . $optionsHidden . '>Select choices (comma-separated)<input name="fields[' . $index . '][options]" value="' . self::e($options) . '" placeholder="Small, Medium, Large"></label>'
            . '<div data-repeater-settings data-field-types="repeater"' . $repeaterHidden . '><div class="acf-subfield-heading"><strong>Repeater subfields</strong><span class="muted">Add the fields shown in each repeatable row.</span></div><div data-subfield-list>' . $subfieldRows . '</div><template data-subfield-template>' . $subfieldTemplate . '</template><button class="button secondary" type="button" data-add-subfield>Add Sub Field</button></div></article>';
    }

    private static function templateSubfieldRow(int|string $parentIndex, int|string $subIndex, array $field): string
    {
        $type = (string)($field['type'] ?? 'text');
        $optionsHidden = $type === 'select' ? '' : ' hidden';
        return '<div class="acf-subfield-row" data-subfield-row><button class="button secondary" type="button" data-remove-subfield aria-label="Remove subfield">Remove</button>'
            . '<label class="field">Key<input name="fields[' . $parentIndex . '][subfields][' . $subIndex . '][key]" value="' . self::e((string)($field['key'] ?? '')) . '" placeholder="item_name"></label>'
            . '<label class="field">Label<input name="fields[' . $parentIndex . '][subfields][' . $subIndex . '][label]" value="' . self::e((string)($field['label'] ?? '')) . '" placeholder="Item name"></label>'
            . '<label class="field">Type<select name="fields[' . $parentIndex . '][subfields][' . $subIndex . '][type]" data-subfield-type>' . self::fieldTypeOptions($type, true) . '</select></label>'
            . '<label class="field" data-subfield-options' . $optionsHidden . '>Select choices<input name="fields[' . $parentIndex . '][subfields][' . $subIndex . '][options]" value="' . self::e(implode(', ', is_array($field['options'] ?? null) ? $field['options'] : [])) . '" placeholder="First, Second"></label>'
            . '<label class="check"><input type="checkbox" name="fields[' . $parentIndex . '][subfields][' . $subIndex . '][required]" value="1"' . (!empty($field['required']) ? ' checked' : '') . '> Required</label></div>';
    }

    private static function validateCustomFields(array $definitions, mixed $values): array
    {
        if (!is_array($values)) AdminPanelController::fail('Custom field values are invalid.');
        $validated = [];
        foreach ($definitions as $field) {
            if (!is_array($field)) continue;
            $key = (string)($field['key'] ?? '');
            $type = (string)($field['type'] ?? 'text');
            $raw = $values[$key] ?? null;
            if ($type !== 'repeater') {
                $validated[$key] = self::validateFieldValue($field, $raw);
                continue;
            }
            if ($raw !== null && !is_array($raw)) AdminPanelController::fail('Repeater field values are invalid.');
            $rows = [];
            foreach (is_array($raw) ? $raw : [] as $row) {
                if (!is_array($row)) AdminPanelController::fail('Repeater rows must be objects.');
                $hasValues = false;
                foreach ($field['subfields'] ?? [] as $subfield) {
                    if (!is_array($subfield)) continue;
                    $subValue = $row[$subfield['key']] ?? null;
                    $hasValue = ($subfield['type'] ?? '') === 'checkbox'
                        ? filter_var($subValue, FILTER_VALIDATE_BOOLEAN)
                        : (is_array($subValue) ? count($subValue) > 0 : trim((string)($subValue ?? '')) !== '');
                    $hasValues = $hasValues || $hasValue;
                }
                if (!$hasValues) continue;
                $validatedRow = [];
                foreach ($field['subfields'] ?? [] as $subfield) {
                    if (!is_array($subfield)) continue;
                    $subKey = (string)($subfield['key'] ?? '');
                    $validatedRow[$subKey] = self::validateFieldValue($subfield, $row[$subKey] ?? null);
                }
                $rows[] = $validatedRow;
                if (count($rows) > 50) AdminPanelController::fail('A repeater can contain at most 50 rows.');
            }
            if (!empty($field['required']) && !$rows) AdminPanelController::fail('Add at least one row to ' . (string)($field['label'] ?? $key) . '.');
            $validated[$key] = $rows;
        }
        return $validated;
    }

    private static function validateFieldValue(array $field, mixed $raw): mixed
    {
        $key = (string)($field['key'] ?? '');
        $label = (string)($field['label'] ?? $key);
        $type = (string)($field['type'] ?? 'text');
        if ($type === 'checkbox') {
            $checked = filter_var($raw, FILTER_VALIDATE_BOOLEAN);
            if (!empty($field['required']) && !$checked) AdminPanelController::fail('Required custom field must be checked: ' . $label);
            return $checked;
        }
        if ($type === 'gallery') {
            if ($raw !== null && !is_array($raw)) AdminPanelController::fail('Gallery field values are invalid.');
            $images = array_values(array_unique(array_filter(is_array($raw) ? $raw : [], 'is_string')));
            if (!empty($field['required']) && !$images) AdminPanelController::fail('Select at least one image for ' . $label . '.');
            if (count($images) > 50) AdminPanelController::fail('A gallery can contain at most 50 images.');
            foreach ($images as $image) if (!self::isSafeUrl($image)) AdminPanelController::fail('Gallery images must use an https URL or local path.');
            return $images;
        }
        if (is_array($raw)) AdminPanelController::fail('Custom field values are invalid.');
        $value = trim((string)($raw ?? ''));
        if (!empty($field['required']) && $value === '') AdminPanelController::fail('Required custom field missing: ' . $label);
        if ($value === '') return '';
        if (in_array($type, ['url', 'image'], true) && !self::isSafeUrl($value)) AdminPanelController::fail('Custom image/link field must use an https URL or local path.');
        if ($type === 'number' && filter_var($value, FILTER_VALIDATE_FLOAT) === false) AdminPanelController::fail('Enter a valid number for ' . $label . '.');
        if ($type === 'select' && !in_array($value, $field['options'] ?? [], true)) AdminPanelController::fail('Choose a valid option for ' . $label . '.');
        if (mb_strlen($value) > (in_array($type, ['textarea', 'editor'], true) ? 20000 : 1000)) AdminPanelController::fail('Custom field value is too long.');
        return $value;
    }

    private static function decodeSections(string $raw): array
    {
        $sections = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($sections) || count($sections) > 100) AdminPanelController::fail('Page blocks are invalid.');
        $validated = [];
        foreach ($sections as $section) {
            if (!is_array($section)) AdminPanelController::fail('Each content block must be an object.');
            $type = (string)($section['type'] ?? '');
            $content = is_array($section['content'] ?? null) ? $section['content'] : [];
            if (!in_array($type, self::SECTION_TYPES, true)) AdminPanelController::fail('Choose a supported content block.');
            $label = trim((string)($section['label'] ?? '')) ?: ucfirst(str_replace('_', ' ', $type));
            if (mb_strlen($label) > 160) AdminPanelController::fail('Content block label is too long.');
            if (isset($content['url']) && $content['url'] !== '' && !self::isSafeUrl($content['url'])) AdminPanelController::fail('Images and links must use https URLs or local paths.');
            foreach ($content as $key => $value) {
                if (is_string($value) && mb_strlen($value) > 20000) AdminPanelController::fail('Content block text is too long.');
                if (!in_array($key, ['text', 'level', 'url', 'label', 'alt', 'caption', 'perPage'], true)) AdminPanelController::fail('Unsupported content field.');
            }
            $validated[] = ['type' => $type, 'label' => $label, 'content' => $content];
        }
        return $validated;
    }

    private static function publishAt(string $value, string $status): ?string
    {
        $value = trim($value);
        if ($value === '') {
            if ($status === 'scheduled') AdminPanelController::fail('Scheduled content needs a publish date.');
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))) AdminPanelController::fail('Enter a valid publish date.');
        return $date->format('Y-m-d H:i:s');
    }

    private static function validatedIds(mixed $raw): array
    {
        if (!is_array($raw)) return [];
        return array_values(array_unique(array_filter(array_map(
            static fn($value) => filter_var($value, FILTER_VALIDATE_INT),
            $raw,
        ), static fn($value) => $value !== false && $value > 0)));
    }

    public static function safeUrlValue(mixed $raw, int $maxLength): ?string
    {
        $value = trim((string)$raw);
        if ($value === '') return null;
        if (!self::isSafeUrl($value)) AdminPanelController::fail('URL fields must use https or a local path.');
        return AdminPanelController::nullableText($value, $maxLength);
    }

    private static function isSafeUrl(mixed $raw): bool
    {
        if (!is_string($raw)) return false;
        $value = trim($raw);
        if ($value !== '' && str_starts_with($value, '/') && !str_starts_with($value, '//')) return true;
        if (preg_match('#^https://[^\s]+$#i', $value) === 1) return true;
        if (preg_match('#^http://[^\s]+$#i', $value) !== 1) return false;
        $parts = parse_url($value);
        return is_array($parts) && in_array(strtolower((string)($parts['host'] ?? '')), ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }

    private static function frontendUrl(): string
    {
        $origins = array_filter(array_map('trim', explode(',', getenv('FRONTEND_ORIGINS') ?: 'http://localhost:3000')));
        return rtrim((string)reset($origins), '/');
    }

    private static function e(string $value): string
    {
        return AdminPanelController::e($value);
    }
}
