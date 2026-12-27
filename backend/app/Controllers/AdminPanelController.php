<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use PDO;

final class AdminPanelController
{
    private const PRODUCT_STATUSES = ['draft', 'published', 'archived'];
    private const BOOKING_STATUSES = ['pending', 'confirmed', 'processing', 'completed', 'cancelled'];
    private const PAGE_STATUSES = ['draft', 'published', 'scheduled'];

    public static function dashboard(): never
    {
        $admin = self::requireAdmin();
        $requestedView = (string)($_GET['view'] ?? 'overview');
        $view = in_array($requestedView, ['overview', 'products', 'product-options', 'reviews', 'categories', 'bookings', 'payments', 'homepage', 'offer-popup', 'pages', 'posts', 'templates', 'navigation', 'media', 'appearance', 'settings', 'footer'], true)
            ? $requestedView
            : 'overview';
        $content = match ($view) {
            'products' => self::productsView($admin),
            'product-options' => self::productOptionsView(),
            'reviews' => ProductReviewAdminController::view(),
            'categories' => self::productsView($admin, true),
            'bookings' => self::bookingsView(),
            'payments' => self::paymentsView(),
            'homepage' => self::homepageView(),
            'offer-popup' => OfferPopupAdminController::view(),
            'pages' => CmsAdminController::pagesView(),
            'posts' => CmsAdminController::postsView(),
            'templates' => CmsAdminController::templatesView(),
            'navigation' => self::navigationView(),
            'media' => self::mediaView(),
            'appearance' => CmsAdminController::appearanceView(),
            'settings' => self::settingsView($admin),
            'footer' => FooterAdminController::view(),
            default => self::overviewView(),
        };
        $title = match ($view) {
            'products' => 'Products',
            'product-options' => 'Product options',
            'reviews' => 'Product reviews',
            'categories' => 'Product categories',
            'bookings' => 'Bookings',
            'payments' => 'Product payments',
            'homepage' => 'Homepage',
            'offer-popup' => 'Offer Popup',
            'pages' => 'Pages & sections',
            'posts' => 'Posts',
            'templates' => 'Page templates',
            'navigation' => 'Navigation',
            'media' => 'Media library',
            'appearance' => 'Appearance',
            'settings' => 'Store settings',
            'footer' => 'Footer Management',
            default => 'Overview',
        };
        self::render($admin, $view, $title, $content);
    }

    public static function saveProduct(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $rawId = (string)($request->body['id'] ?? '');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $name = trim((string)($request->body['name'] ?? ''));
        $slug = self::slug((string)($request->body['slug'] ?? ''), $name);
        $sku = trim((string)($request->body['sku'] ?? '')) ?: null;
        $price = filter_var($request->body['price'] ?? null, FILTER_VALIDATE_FLOAT);
        $salePriceInput = trim((string)($request->body['salePrice'] ?? ''));
        $salePrice = $salePriceInput === '' ? null : filter_var($salePriceInput, FILTER_VALIDATE_FLOAT);
        $stock = filter_var($request->body['stock'] ?? 0, FILTER_VALIDATE_INT);
        $status = (string)($request->body['status'] ?? 'draft');
        if ($rawId !== '' && ($id === false || $id < 1)) self::fail('Invalid product.');
        if ($name === '' || mb_strlen($name) > 220 || $slug === '' || $price === false || $price < 0 || $price > 100000000
            || ($salePrice !== null && ($salePrice === false || $salePrice < 0 || $salePrice > 100000000))
            || $stock === false || $stock < 0 || !in_array($status, self::PRODUCT_STATUSES, true)) {
            self::fail('Check product name, slug, prices, stock, and status.');
        }
        $db = Database::connection();
        $duplicate = $db->prepare('SELECT id FROM products WHERE slug = ? AND id <> ? LIMIT 1');
        $duplicate->execute([$slug, $id ?: 0]);
        if ($duplicate->fetchColumn()) self::fail('That product slug is already in use.');
        if ($sku !== null) {
            $duplicate = $db->prepare('SELECT id FROM products WHERE sku = ? AND id <> ? LIMIT 1');
            $duplicate->execute([$sku, $id ?: 0]);
            if ($duplicate->fetchColumn()) self::fail('That product SKU is already in use.');
        }

        $categoryIds = array_values(array_unique(array_filter(array_map(
            static fn($value) => filter_var($value, FILTER_VALIDATE_INT),
            is_array($request->body['categories'] ?? null) ? $request->body['categories'] : [],
        ), static fn($value) => $value !== false && $value > 0)));
        if ($categoryIds) {
            $marks = implode(',', array_fill(0, count($categoryIds), '?'));
            $check = $db->prepare("SELECT COUNT(*) FROM categories WHERE id IN ($marks)");
            $check->execute($categoryIds);
            if ((int)$check->fetchColumn() !== count($categoryIds)) self::fail('One or more selected categories no longer exist.');
        }

        $fields = [
            $name, $slug, $sku, trim((string)($request->body['shortDescription'] ?? '')) ?: null,
            trim((string)($request->body['description'] ?? '')) ?: null, $price, $salePrice,
            $stock, self::productOptionValue($db, 'material', $request->body['material'] ?? ''),
            self::nullableText($request->body['thakurType'] ?? '', 120),
            self::productOptionValue($db, 'size', $request->body['size'] ?? ''),
            self::productOptionValue($db, 'color', $request->body['color'] ?? ''),
            self::nullableText($request->body['image'] ?? '', 1000), $status,
            !empty($request->body['featured']) ? 1 : 0,
            !empty($request->body['bestseller']) ? 1 : 0,
            !empty($request->body['newArrival']) ? 1 : 0,
            !empty($request->body['combo']) ? 1 : 0,
            self::nullableText($request->body['seoTitle'] ?? '', 255),
            self::nullableText($request->body['metaDescription'] ?? '', 320),
            CmsAdminController::safeUrlValue($request->body['canonicalUrl'] ?? '', 1000),
            !empty($request->body['noindex']) ? 1 : 0,
        ];
        $rawVariations = $request->body['variations'] ?? [];
        if (!is_array($rawVariations) || count($rawVariations) > 100) self::fail('A product may have up to 100 variations.');
        $variations = [];
        $seenVariationSkus = [];
        foreach ($rawVariations as $row) {
            if (!is_array($row)) self::fail('Variation rows must be valid forms.');
            $skuValue = self::nullableText($row['sku'] ?? '', 100);
            $colorValue = self::productOptionValue($db, 'color', $row['color'] ?? '');
            $materialValue = self::productOptionValue($db, 'material', $row['material'] ?? '');
            $sizeValue = self::productOptionValue($db, 'size', $row['size'] ?? '');
            $priceValue = trim((string)($row['price'] ?? ''));
            $saleValue = trim((string)($row['salePrice'] ?? ''));
            $stockValue = filter_var($row['stock'] ?? 0, FILTER_VALIDATE_INT);
            $imageValue = CmsAdminController::safeUrlValue($row['image'] ?? '', 1000);
            if ($skuValue === null && $colorValue === null && $materialValue === null && $sizeValue === null
                && $priceValue === '' && $saleValue === '' && $imageValue === null) continue;
            $variationPrice = filter_var($priceValue, FILTER_VALIDATE_FLOAT);
            $variationSale = $saleValue === '' ? null : filter_var($saleValue, FILTER_VALIDATE_FLOAT);
            if (($colorValue === null && $materialValue === null && $sizeValue === null)
                || $variationPrice === false || $variationPrice < 0 || $variationPrice > 100000000
                || ($variationSale !== null && ($variationSale === false || $variationSale < 0 || $variationSale > $variationPrice))
                || $stockValue === false || $stockValue < 0) {
                self::fail('Each variation needs at least one option and a valid price, sale price, and stock value.');
            }
            if ($skuValue !== null) {
                if (isset($seenVariationSkus[$skuValue])) self::fail('Variation SKUs must be unique.');
                $seenVariationSkus[$skuValue] = true;
                $duplicate = $db->prepare('SELECT id FROM product_variations WHERE sku = ? AND product_id <> ? LIMIT 1');
                $duplicate->execute([$skuValue, $id ?: 0]);
                if ($duplicate->fetchColumn()) self::fail('That variation SKU is already in use.');
            }
            $variations[] = [
                'sku' => $skuValue,
                'color' => $colorValue,
                'material' => $materialValue,
                'size' => $sizeValue,
                'price' => $variationPrice,
                'salePrice' => $variationSale,
                'image' => $imageValue,
                'stock' => $stockValue,
            ];
        }
        if ($variations && $sku !== null) {
            $variationSkus = array_fill_keys(array_filter(array_column($variations, 'sku')), true);
            if (isset($variationSkus[$sku])) self::fail('A variation SKU must be different from its parent product SKU.');
        }
        $productSkuCheck = $db->prepare('SELECT id FROM products WHERE sku = ? AND id <> ? LIMIT 1');
        foreach ($variations as $variation) {
            if ($variation['sku'] === null) continue;
            $productSkuCheck->execute([$variation['sku'], $id ?: 0]);
            if ($productSkuCheck->fetchColumn()) self::fail('A variation SKU is already used by a product.');
        }
        $db->beginTransaction();
        try {
            if ($id) {
                $exists = $db->prepare('SELECT id FROM products WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    $db->rollBack();
                    self::fail('Product not found.');
                }
                $statement = $db->prepare('UPDATE products SET name=?, slug=?, sku=?, short_description=?, description=?, price=?, sale_price=?, stock=?, material=?, thakur_type=?, size=?, color=?, image_url=?, status=?, is_featured=?, is_bestseller=?, is_new_arrival=?, is_combo=?, seo_title=?, meta_description=?, canonical_url=?, noindex=? WHERE id=?');
                $statement->execute([...$fields, $id]);
                $productId = $id;
                $action = 'product.updated';
            } else {
                $statement = $db->prepare('INSERT INTO products (name, slug, sku, short_description, description, price, sale_price, stock, material, thakur_type, size, color, image_url, status, is_featured, is_bestseller, is_new_arrival, is_combo, seo_title, meta_description, canonical_url, noindex) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $statement->execute($fields);
                $productId = (int)$db->lastInsertId();
                $action = 'product.created';
            }
            $db->prepare('UPDATE product_variations SET is_active = 0 WHERE product_id = ?')->execute([$productId]);
            $variationInsert = $db->prepare('INSERT INTO product_variations (product_id, sku, color, material, size, price, sale_price, image_url, stock, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
            $variationLookupBySku = $db->prepare('SELECT id FROM product_variations WHERE product_id = ? AND sku = ? LIMIT 1');
            $variationLookupByOptions = $db->prepare('SELECT id FROM product_variations WHERE product_id = ? AND color <=> ? AND material <=> ? AND size <=> ? LIMIT 1');
            $variationUpdate = $db->prepare('UPDATE product_variations SET sku = ?, color = ?, material = ?, size = ?, price = ?, sale_price = ?, image_url = ?, stock = ?, is_active = 1 WHERE id = ? AND product_id = ?');
            foreach ($variations as $variation) {
                $existingVariationId = null;
                if ($variation['sku'] !== null) {
                    $variationLookupBySku->execute([$productId, $variation['sku']]);
                    $existingVariationId = $variationLookupBySku->fetchColumn() ?: null;
                } else {
                    $variationLookupByOptions->execute([$productId, $variation['color'], $variation['material'], $variation['size']]);
                    $existingVariationId = $variationLookupByOptions->fetchColumn() ?: null;
                }
                $variationValues = [
                    $variation['sku'],
                    $variation['color'],
                    $variation['material'],
                    $variation['size'],
                    $variation['price'],
                    $variation['salePrice'],
                    $variation['image'],
                    $variation['stock'],
                ];
                if ($existingVariationId !== null) {
                    $variationUpdate->execute([...$variationValues, $existingVariationId, $productId]);
                } else {
                    $variationInsert->execute([$productId, ...$variationValues]);
                }
            }
            $db->prepare('DELETE FROM product_categories WHERE product_id = ?')->execute([$productId]);
            $link = $db->prepare('INSERT INTO product_categories (product_id, category_id) VALUES (?, ?)');
            foreach ($categoryIds as $categoryId) $link->execute([$productId, $categoryId]);
            self::audit($db, $admin, $action, 'product', $productId);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::flash('Product saved.');
        Response::redirect('/admin?view=products');
    }

    public static function deleteProduct(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $id = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) self::fail('Invalid product.');
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $check = $db->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE');
            $check->execute([$id]);
            if (!$check->fetchColumn()) {
                $db->rollBack();
                self::fail('Product not found.');
            }
            $db->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
            self::audit($db, $admin, 'product.deleted', 'product', (int)$id);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::flash('Product deleted. Existing orders keep their saved item details.');
        Response::redirect('/admin?view=products');
    }

    public static function saveCategory(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $rawId = (string)($request->body['id'] ?? '');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $name = trim((string)($request->body['name'] ?? ''));
        $slug = self::slug((string)($request->body['slug'] ?? ''), $name);
        if (($rawId !== '' && ($id === false || $id < 1)) || $name === '' || mb_strlen($name) > 160 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) self::fail('Enter a category name and valid slug.');
        if (!is_string($request->body['bannerImage'] ?? '')) self::fail('Choose a valid category banner image URL.');
        $db = Database::connection();
        $check = $db->prepare('SELECT id FROM categories WHERE slug = ? AND id <> ? LIMIT 1');
        $check->execute([$slug, $id ?: 0]);
        if ($check->fetchColumn()) self::fail('That category slug already exists.');
        $values = [
            $name, $slug, self::nullableText($request->body['description'] ?? '', 10000),
            self::nullableText($request->body['image'] ?? '', 1000),
            CmsAdminController::safeUrlValue($request->body['bannerImage'] ?? '', 1000),
        ];
        if ($id) {
            $exists = $db->prepare('SELECT id, name, slug FROM categories WHERE id = ?');
            $exists->execute([$id]);
            $existingCategory = $exists->fetch();
            if (!$existingCategory) self::fail('Category not found.');
            $update = $db->prepare('UPDATE categories SET name=?, slug=?, description=?, image_url=?, banner_image_url=? WHERE id=?');
            $update->execute([...$values, $id]);
            $updateMenuLinks = $db->prepare('UPDATE menu_items SET label = IF(label = ?, ?, label), url = ? WHERE url = ?');
            $updateMenuLinks->execute([
                $existingCategory['name'],
                $name,
                '/category/' . $slug,
                '/category/' . $existingCategory['slug'],
            ]);
            self::audit($db, $admin, 'category.updated', 'category', (int)$id);
            self::flash('Category saved.');
        } else {
            $insert = $db->prepare('INSERT INTO categories (name, slug, description, image_url, banner_image_url, is_active, sort_order) VALUES (?, ?, ?, ?, ?, 1, 0)');
            $insert->execute($values);
            self::audit($db, $admin, 'category.created', 'category', (int)$db->lastInsertId());
            self::flash('Category added.');
        }
        Response::redirect('/admin?view=categories');
    }

    private static function homepageView(): string
    {
        self::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $query = $db->prepare('SELECT id FROM pages WHERE slug = ? AND status = ? LIMIT 1');
        $query->execute(['home', 'published']);
        $cmsHomeId = $query->fetchColumn();
        if ($cmsHomeId) {
            return '<section class="panel"><h2>Homepage is using the page builder</h2><p class="muted">A published CMS page with the slug <strong>home</strong> currently replaces the storefront homepage. Edit that page and its sections here.</p><a class="button" href="' . Response::url('/admin?view=pages&edit=' . (int)$cmsHomeId) . '">Edit homepage content</a></section>';
        }

        $query = $db->prepare('SELECT setting_value FROM website_settings WHERE setting_key = ? LIMIT 1');
        $query->execute(['homepage']);
        $saved = json_decode((string)($query->fetchColumn() ?: '{}'), true);
        $settings = self::homepageSettings(is_array($saved) ? $saved : []);
        $media = $db->query('SELECT storage_path, original_name, title, mime_type FROM media ORDER BY created_at DESC LIMIT 500')->fetchAll();
        $imageMedia = array_values(array_filter($media, static fn(array $item): bool => str_starts_with((string)($item['mime_type'] ?? ''), 'image/')));
        $fields = '<fieldset><legend>Hero</legend><div class="form-grid">'
            . self::input('Main heading', 'heroHeading', $settings['heroHeading'], true)
            . self::input('Heading second line', 'heroSubheading', $settings['heroSubheading'])
            . self::input('Animated names (comma separated)', 'heroNames', $settings['heroNames'])
            . self::input('Starting price', 'heroStartingPrice', $settings['heroStartingPrice'])
            . self::textarea('Hero description', 'heroDescription', $settings['heroDescription'], 4)
            . CmsAdminController::mediaPicker('Hero slide image 1', 'heroSlide1', $settings['heroSlide1'], $imageMedia)
            . CmsAdminController::mediaPicker('Hero slide image 2', 'heroSlide2', $settings['heroSlide2'], $imageMedia)
            . CmsAdminController::mediaPicker('Hero slide image 3', 'heroSlide3', $settings['heroSlide3'], $imageMedia)
            . '</div></fieldset><fieldset><legend>Our Store</legend><div class="form-grid">'
            . self::input('Section heading', 'ourStoreTitle', $settings['ourStoreTitle'])
            . self::textarea('Section description', 'ourStoreDescription', $settings['ourStoreDescription'], 3)
            . '</div><p class="muted">The starting photos below are labeled demo visuals. Replace them with real shop photos or an MP4/WebM video from Media Library before using this section to represent your store.</p>';
        for ($index = 1; $index <= 5; $index++) {
            $slide = $settings['ourStoreSlides'][$index - 1] ?? [];
            $fields .= self::homepageMediaPicker($index, is_array($slide) ? $slide : [], $media);
        }
        $fields .= '</fieldset><fieldset><legend>Homepage sections</legend><div class="form-grid">'
            . self::input('Categories heading', 'categoriesTitle', $settings['categoriesTitle'])
            . self::input('Categories description', 'categoriesSubtitle', $settings['categoriesSubtitle'])
            . self::input('Combo heading', 'comboTitle', $settings['comboTitle'])
            . self::input('Combo description', 'comboSubtitle', $settings['comboSubtitle'])
            . self::input('Bestsellers heading', 'bestsellersTitle', $settings['bestsellersTitle'])
            . self::input('Bestsellers description', 'bestsellersSubtitle', $settings['bestsellersSubtitle'])
            . self::input('New arrivals heading', 'newArrivalsTitle', $settings['newArrivalsTitle'])
            . self::input('New arrivals description', 'newArrivalsSubtitle', $settings['newArrivalsSubtitle'])
            . self::input('WhatsApp section heading', 'whatsappTitle', $settings['whatsappTitle'])
            . self::textarea('WhatsApp section description', 'whatsappDescription', $settings['whatsappDescription'], 3)
            . self::input('WhatsApp button label', 'whatsappButton', $settings['whatsappButton'])
            . '</div><div class="quick-actions">'
            . self::check('showCategories', 'Show categories', $settings['showCategories'])
            . self::check('showCombos', 'Show combos', $settings['showCombos'])
            . self::check('showBestsellers', 'Show bestsellers', $settings['showBestsellers'])
            . self::check('showNewArrivals', 'Show new arrivals', $settings['showNewArrivals'])
            . self::check('showOurStore', 'Show Our Store section', $settings['showOurStore'])
            . self::check('showWhatsApp', 'Show WhatsApp section', $settings['showWhatsApp'])
            . self::check('showReviews', 'Show reviews', $settings['showReviews'])
            . self::check('showPujaFardo', 'Show Puja Fardo section', $settings['showPujaFardo'])
            . '</div></fieldset><fieldset><legend>Homepage SEO</legend><div class="form-grid">'
            . self::input('SEO title', 'seoTitle', $settings['seoTitle'])
            . self::textarea('Meta description', 'metaDescription', $settings['metaDescription'], 3)
            . '</div></fieldset>';

        return '<section class="panel"><h2>Edit storefront homepage</h2><p class="muted">These settings edit the current homepage without replacing its existing design. Upload or choose images in the Media Library.</p><form method="post" action="' . Response::url('/admin/homepage/save') . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '">' . $fields . '<button class="button" type="submit">Save homepage</button> <a class="button secondary" href="' . self::e(CmsAdminController::storefrontUrl()) . '" target="_blank" rel="noopener">Preview storefront</a></form></section>';
    }

    private static function homepageMediaPicker(int $index, array $slide, array $media): string
    {
        $type = in_array($slide['type'] ?? null, ['image', 'video'], true) ? $slide['type'] : 'image';
        $src = is_string($slide['src'] ?? null) ? $slide['src'] : '';
        $caption = is_string($slide['caption'] ?? null) ? $slide['caption'] : '';
        $alt = is_string($slide['alt'] ?? null) ? $slide['alt'] : '';
        $urlId = 'our_store_media_' . $index;
        $typeId = $urlId . '_type';
        $previewId = $urlId . '_preview';
        $options = '<option value="">Select uploaded photo or video…</option>';
        foreach ($media as $item) {
            $mime = (string)($item['mime_type'] ?? '');
            if (!str_starts_with($mime, 'image/') && !str_starts_with($mime, 'video/')) continue;
            $url = self::homepageMediaUrl((string)$item['storage_path']);
            $mediaType = str_starts_with($mime, 'video/') ? 'video' : 'image';
            $label = ($mediaType === 'video' ? 'Video · ' : 'Photo · ') . (string)($item['title'] ?: $item['original_name']);
            $selected = $src === $url ? ' selected' : '';
            $options .= '<option value="' . self::e($url) . '" data-media-type="' . $mediaType . '"' . $selected . '>' . self::e($label) . '</option>';
        }

        $previewUrl = $src === '' ? '' : self::homepageMediaUrl($src);
        $imagePreview = $type === 'image' && $previewUrl !== ''
            ? '<img src="' . self::e($previewUrl) . '" alt="' . self::e($alt) . '">'
            : '<img alt="" hidden>';
        $videoPreview = $type === 'video' && $previewUrl !== ''
            ? '<video src="' . self::e($previewUrl) . '" controls muted playsinline preload="metadata"></video>'
            : '<video controls muted playsinline preload="metadata" hidden></video>';

        return '<fieldset data-homepage-slide><legend>Slide ' . $index . '</legend><div class="form-grid">'
            . '<label class="field">Media type<select id="' . $typeId . '" name="ourStoreSlide' . $index . 'Type" data-media-type-select><option value="image"' . ($type === 'image' ? ' selected' : '') . '>Photo</option><option value="video"' . ($type === 'video' ? ' selected' : '') . '>Video</option></select></label>'
            . '<label class="field">Photo or direct MP4/WebM URL<input id="' . $urlId . '" name="ourStoreSlide' . $index . '" data-media-url value="' . self::e($src) . '" placeholder="Paste a URL or choose uploaded media"></label>'
            . '<label class="field">Choose from Media Library<select data-media-picker data-target="#' . $urlId . '" data-type-target="#' . $typeId . '" data-preview="#' . $previewId . '">' . $options . '</select></label>'
            . self::input('Visible caption', 'ourStoreSlide' . $index . 'Caption', $caption)
            . self::input('Image alt text', 'ourStoreSlide' . $index . 'Alt', $alt)
            . '</div><div id="' . $previewId . '" data-media-preview style="display:flex;gap:12px;align-items:flex-start;margin:12px 0">' . str_replace('<img ', '<img style="max-width:320px;max-height:220px;object-fit:contain;border-radius:8px" ', $imagePreview) . str_replace('<video ', '<video style="max-width:320px;max-height:220px;border-radius:8px;background:#1a1a1a" ', $videoPreview) . '</div></fieldset>';
    }

    private static function homepageMediaUrl(string $path): string
    {
        if (preg_match('#^https?://#i', $path)) return $path;
        if (str_starts_with($path, '/images/')) return rtrim(CmsAdminController::storefrontUrl(), '/') . $path;
        $base = rtrim((string)(getenv('APP_URL') ?: ''), '/');
        return $base === '' ? Response::url($path) : $base . '/' . ltrim($path, '/');
    }

    public static function saveHomepage(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $defaults = self::homepageSettings([]);
        $textFields = [
            'heroHeading' => 160,
            'heroSubheading' => 160,
            'heroNames' => 500,
            'heroDescription' => 3000,
            'heroStartingPrice' => 40,
            'categoriesTitle' => 160,
            'categoriesSubtitle' => 300,
            'comboTitle' => 160,
            'comboSubtitle' => 300,
            'bestsellersTitle' => 160,
            'bestsellersSubtitle' => 300,
            'newArrivalsTitle' => 160,
            'newArrivalsSubtitle' => 300,
            'ourStoreTitle' => 160,
            'ourStoreDescription' => 1500,
            'whatsappTitle' => 160,
            'whatsappDescription' => 1000,
            'whatsappButton' => 100,
            'seoTitle' => 255,
            'metaDescription' => 320,
        ];
        $settings = [];
        foreach ($textFields as $key => $limit) {
            $rawValue = $request->body[$key] ?? '';
            if (!is_string($rawValue)) self::fail('Homepage text fields must contain text values.');
            $value = trim($rawValue);
            if ($value === '') $value = $defaults[$key];
            if (mb_strlen($value) > $limit) self::fail('Homepage text fields are too long.');
            $settings[$key] = $value;
        }
        foreach (['heroSlide1', 'heroSlide2', 'heroSlide3'] as $key) {
            $rawImage = $request->body[$key] ?? '';
            if (!is_string($rawImage)) self::fail('Choose a valid homepage slider image URL.');
            $settings[$key] = CmsAdminController::safeUrlValue($rawImage, 1000);
            if ($settings[$key] === null) self::fail('Choose all three homepage slider images.');
        }
        $settings['ourStoreSlides'] = [];
        for ($index = 1; $index <= 5; $index++) {
            $rawUrl = $request->body['ourStoreSlide' . $index] ?? '';
            $rawType = $request->body['ourStoreSlide' . $index . 'Type'] ?? 'image';
            $rawCaption = $request->body['ourStoreSlide' . $index . 'Caption'] ?? '';
            $rawAlt = $request->body['ourStoreSlide' . $index . 'Alt'] ?? '';
            if (!is_string($rawUrl) || !is_string($rawType) || !is_string($rawCaption) || !is_string($rawAlt)) {
                self::fail('Our Store slide fields must contain text values.');
            }
            $rawUrl = trim($rawUrl);
            if ($rawUrl === '') continue;
            if (!in_array($rawType, ['image', 'video'], true)) self::fail('Choose an image or video for each Our Store slide.');
            $url = CmsAdminController::safeUrlValue($rawUrl, 1000);
            if ($url === null) self::fail('Choose a valid Our Store media URL.');
            $mediaPath = (string)parse_url($url, PHP_URL_PATH);
            if ($rawType === 'video' && !preg_match('/\.(?:mp4|webm)$/i', $mediaPath)) {
                self::fail('Store videos must be direct MP4 or WebM URLs.');
            }
            if ($rawType === 'image' && preg_match('/\.(?:mp4|webm)$/i', $mediaPath)) self::fail('Choose Photo as the media type only for images.');
            $caption = trim($rawCaption);
            $alt = trim($rawAlt);
            if (mb_strlen($caption) > 200 || mb_strlen($alt) > 255) self::fail('Our Store slide text is too long.');
            $settings['ourStoreSlides'][] = [
                'type' => $rawType,
                'src' => $url,
                'caption' => $caption,
                'alt' => $alt,
            ];
        }
        foreach (['showCategories', 'showCombos', 'showBestsellers', 'showNewArrivals', 'showOurStore', 'showWhatsApp', 'showReviews', 'showPujaFardo'] as $key) {
            $settings[$key] = !empty($request->body[$key]);
        }

        $db = Database::connection();
        $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $query = $db->prepare('INSERT INTO website_settings (setting_key, setting_value, is_public) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_public = 1');
        $query->execute(['homepage', $json]);
        self::audit($db, $admin, 'homepage.updated', 'website_settings', 'homepage');
        self::flash('Homepage settings saved.');
        Response::redirect('/admin?view=homepage');
    }

    public static function deleteCategory(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $id = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) self::fail('Invalid category.');
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $check = $db->prepare('SELECT id, slug FROM categories WHERE id = ? FOR UPDATE');
            $check->execute([$id]);
            $category = $check->fetch();
            if (!$category) {
                $db->rollBack();
                self::fail('Category not found.');
            }
            $db->prepare('DELETE FROM menu_items WHERE url = ?')->execute(['/category/' . $category['slug']]);
            $db->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            self::audit($db, $admin, 'category.deleted', 'category', (int)$id);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::flash('Category deleted. Products were kept and detached from this category.');
        Response::redirect('/admin?view=categories');
    }

    private static function navigationView(): string
    {
        self::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $query = $db->prepare('SELECT id, name FROM menus WHERE location = ? LIMIT 1');
        $query->execute(['header']);
        $menu = $query->fetch() ?: ['id' => '', 'name' => 'Main navigation'];
        $items = [];
        if ($menu['id']) {
            $query = $db->prepare('SELECT id, parent_id, label, url FROM menu_items WHERE menu_id = ? ORDER BY sort_order, id');
            $query->execute([$menu['id']]);
            $items = $query->fetchAll();
        }
        $rootItems = array_values(array_filter($items, static fn(array $item): bool => empty($item['parent_id'])));
        $rows = '';
        foreach ($items as $item) {
            $rows .= self::navigationItemRow(
                $item,
                (string)$item['id'],
                (string)($item['parent_id'] ?? ''),
                $rootItems,
            );
        }
        $pages = $db->query("SELECT title, slug FROM pages WHERE status = 'published' ORDER BY title")->fetchAll();
        $pageShortcuts = '';
        foreach ([['Home', '/'], ['Products', '/products'], ['Puja Fardo', '/puja-fardo']] as [$label, $url]) {
            $pageShortcuts .= '<button class="button secondary" type="button" data-add-page-link data-label="' . self::e($label) . '" data-url="' . self::e($url) . '">Add ' . self::e($label) . '</button>';
        }
        foreach ($pages as $page) {
            if ($page['slug'] === 'home') continue;
            $pageShortcuts .= '<button class="button secondary" type="button" data-add-page-link data-label="' . self::e($page['title']) . '" data-url="/' . self::e($page['slug']) . '">Add ' . self::e($page['title']) . '</button>';
        }
        $categories = $db->query('SELECT name, slug FROM categories WHERE is_active = 1 ORDER BY sort_order, name')->fetchAll();
        $categoryShortcuts = '';
        foreach ($categories as $category) {
            $categoryShortcuts .= '<button class="button secondary" type="button" data-add-category-link data-label="' . self::e($category['name']) . '" data-url="/category/' . self::e($category['slug']) . '">Add ' . self::e($category['name']) . '</button>';
        }
        return '<section class="panel"><h2>Storefront navigation</h2><p class="muted">Add Home, storefront pages, or product categories, then choose a parent to create desktop dropdowns and mobile submenus. Reorder links with the controls below.</p><form method="post" action="' . Response::url('/admin/navigation/save') . '" data-menu-builder><input type="hidden" name="_csrf" value="' . self::csrf() . '"><input type="hidden" name="items_json" value="[]" data-menu-json><div class="form-grid">' . self::input('Menu name', 'name', $menu['name'], true) . '</div><h3>Pages and storefront links</h3><div class="quick-actions">' . $pageShortcuts . '</div><h3>Product categories</h3><div class="quick-actions">' . ($categoryShortcuts ?: '<span class="muted">Create a product category first to add it here.</span>') . '</div><div class="menu-items" data-menu-list>' . $rows . '</div><template data-menu-template>' . self::navigationItemRow([], '__MENU_KEY__', '', $rootItems) . '</template><div class="quick-actions"><button class="button secondary" type="button" data-add-menu-item>Add custom link</button><button class="button" type="submit">Save navigation</button></div></form></section>';
    }

    public static function saveNavigation(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $name = trim((string)($request->body['name'] ?? ''));
        $items = json_decode((string)($request->body['items_json'] ?? '[]'), true);
        if ($name === '' || mb_strlen($name) > 120 || !is_array($items) || count($items) > 40) {
            self::fail('Enter a menu name and provide no more than 40 menu links.');
        }
        $validItems = [];
        $keys = [];
        foreach ($items as $item) {
            if (!is_array($item)) AdminPanelController::fail('Each menu link needs a label and destination.');
            if (!is_string($item['key'] ?? null) || !is_string($item['parent'] ?? null) || !is_string($item['label'] ?? null) || !is_string($item['url'] ?? null)) {
                AdminPanelController::fail('Each menu link needs a key, label, and destination.');
            }
            $key = $item['key'];
            $parentKey = $item['parent'];
            $label = trim($item['label']);
            if (!preg_match('/^[a-zA-Z0-9_-]{1,80}$/', $key) || isset($keys[$key])) AdminPanelController::fail('Each menu item needs a unique key.');
            if ($label === '' || mb_strlen($label) > 120) AdminPanelController::fail('Each menu link needs a label of at most 120 characters.');
            $url = CmsAdminController::safeUrlValue($item['url'], 1000);
            if ($url === null) AdminPanelController::fail('Each menu link needs a safe destination URL.');
            $keys[$key] = true;
            $validItems[] = ['key' => $key, 'parent' => $parentKey, 'label' => $label, 'url' => $url];
        }
        $itemByKey = [];
        foreach ($validItems as $item) $itemByKey[$item['key']] = $item;
        foreach ($validItems as $item) {
            if ($item['parent'] === '') continue;
            if (!isset($itemByKey[$item['parent']]) || $item['parent'] === $item['key']) {
                AdminPanelController::fail('Choose an existing different menu item as the submenu parent.');
            }
            if ($itemByKey[$item['parent']]['parent'] !== '') {
                AdminPanelController::fail('Dropdowns can have one submenu level only.');
            }
        }

        $db = Database::connection();
        $db->beginTransaction();
        try {
            $query = $db->prepare('SELECT id FROM menus WHERE location = ? FOR UPDATE');
            $query->execute(['header']);
            $menuId = $query->fetchColumn();
            if ($menuId === false) {
                $insert = $db->prepare('INSERT INTO menus (name, location, is_active) VALUES (?, ?, 1)');
                $insert->execute([$name, 'header']);
                $menuId = (int)$db->lastInsertId();
                $action = 'menu.created';
            } else {
                $menuId = (int)$menuId;
                $update = $db->prepare('UPDATE menus SET name = ?, is_active = 1 WHERE id = ?');
                $update->execute([$name, $menuId]);
                $action = 'menu.updated';
            }
            $db->prepare('DELETE FROM menu_items WHERE menu_id = ?')->execute([$menuId]);
            $insert = $db->prepare('INSERT INTO menu_items (menu_id, parent_id, label, url, sort_order, is_active) VALUES (?, ?, ?, ?, ?, 1)');
            $savedIds = [];
            foreach ($validItems as $index => $item) {
                if ($item['parent'] !== '') continue;
                $insert->execute([$menuId, null, $item['label'], $item['url'], $index]);
                $savedIds[$item['key']] = (int)$db->lastInsertId();
            }
            foreach ($validItems as $index => $item) {
                if ($item['parent'] === '') continue;
                $insert->execute([$menuId, $savedIds[$item['parent']], $item['label'], $item['url'], $index]);
            }
            self::audit($db, $admin, $action, 'menu', $menuId);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::flash('Storefront navigation saved.');
        Response::redirect('/admin?view=navigation');
    }

    private static function navigationItemRow(array $item, string $key = '', string $parentKey = '', array $parentItems = []): string
    {
        $parentOptions = '<option value="">Top level</option>';
        foreach ($parentItems as $parent) {
            if ((string)($parent['id'] ?? '') === $key) continue;
            $parentId = (string)($parent['id'] ?? '');
            $selected = $parentId === $parentKey ? ' selected' : '';
            $parentOptions .= '<option value="' . self::e($parentId) . '"' . $selected . '>' . self::e((string)$parent['label']) . '</option>';
        }
        return '<article class="menu-item-row" data-menu-item data-menu-key="' . self::e($key) . '"><div class="form-grid"><label class="field">Menu label<input data-menu-label value="' . self::e((string)($item['label'] ?? '')) . '" required maxlength="120"></label>'
            . '<label class="field">Destination URL<input data-menu-url value="' . self::e((string)($item['url'] ?? '')) . '" placeholder="/category/slug" required maxlength="1000"></label>'
            . '<label class="field">Submenu under<select data-menu-parent>' . $parentOptions . '</select></label></div>'
            . '<div class="quick-actions"><button class="button secondary" type="button" data-menu-up>Move up</button><button class="button secondary" type="button" data-menu-down>Move down</button><button class="button danger" type="button" data-remove-menu-item>Remove link</button></div></article>';
    }

    public static function updateBooking(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $rawId = (string)($request->body['id'] ?? '');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $status = (string)($request->body['status'] ?? '');
        if (!$id || !in_array($status, self::BOOKING_STATUSES, true)) self::fail('Invalid booking or status.');
        $db = Database::connection();
        $update = $db->prepare('UPDATE bookings SET status = ? WHERE id = ?');
        $update->execute([$status, $id]);
        if ($update->rowCount() === 0) {
            $check = $db->prepare('SELECT id FROM bookings WHERE id = ?');
            $check->execute([$id]);
            if (!$check->fetchColumn()) self::fail('Booking not found.');
        }
        self::audit($db, $admin, 'booking.status_updated', 'booking', $id);
        self::flash('Booking status saved.');
        Response::redirect('/admin?view=bookings');
    }

    public static function savePage(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        self::verifyCsrf($request);
        $rawId = (string)($request->body['id'] ?? '');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $title = trim((string)($request->body['title'] ?? ''));
        $slug = self::slug((string)($request->body['slug'] ?? ''), $title);
        $status = (string)($request->body['status'] ?? 'draft');
        $template = trim((string)($request->body['template'] ?? 'default'));
        $contentRaw = trim((string)($request->body['content'] ?? '{}'));
        $sectionsRaw = trim((string)($request->body['sections'] ?? '[]'));
        $content = json_decode($contentRaw, true);
        $sections = json_decode($sectionsRaw, true);
        if ($rawId !== '' && ($id === false || $id < 1)) self::fail('Invalid page.');
        if ($title === '' || mb_strlen($title) > 220 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)
            || !in_array($status, self::PAGE_STATUSES, true) || $template === '' || mb_strlen($template) > 100
            || json_last_error() !== JSON_ERROR_NONE || !is_array($content) || !is_array($sections) || count($sections) > 100) {
            self::fail('Check page title, slug, status, and valid JSON content/sections.');
        }
        $publishAtRaw = trim((string)($request->body['publishAt'] ?? ''));
        $publishAt = null;
        if ($publishAtRaw !== '') {
            $date = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $publishAtRaw);
            $dateErrors = \DateTimeImmutable::getLastErrors();
            if (!$date || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))) self::fail('Enter a valid publish date.');
            $publishAt = $date->format('Y-m-d H:i:s');
        }
        if ($status === 'scheduled' && $publishAt === null) self::fail('Scheduled pages need a publish date.');
        foreach ($sections as $section) {
            if (!is_array($section) || trim((string)($section['type'] ?? '')) === '' || mb_strlen((string)$section['type']) > 80
                || trim((string)($section['label'] ?? '')) === '' || mb_strlen((string)$section['label']) > 160
                || !is_array($section['content'] ?? null)) {
                self::fail('Each section needs a type, label, and JSON object/array content.');
            }
        }
        $db = Database::connection();
        $duplicate = $db->prepare('SELECT id FROM pages WHERE slug = ? AND id <> ? LIMIT 1');
        $duplicate->execute([$slug, $id ?: 0]);
        if ($duplicate->fetchColumn()) self::fail('That page slug already exists.');
        $db->beginTransaction();
        try {
            $values = [
                $title, $slug, $template, $status, $publishAt,
                self::nullableText($request->body['featuredImage'] ?? '', 1000),
                self::nullableText($request->body['seoTitle'] ?? '', 255),
                self::nullableText($request->body['metaDescription'] ?? '', 320),
                self::nullableText($request->body['canonicalUrl'] ?? '', 1000),
                !empty($request->body['noindex']) ? 1 : 0,
                json_encode($content, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ];
            if ($id) {
                $exists = $db->prepare('SELECT id FROM pages WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) {
                    $db->rollBack();
                    self::fail('Page not found.');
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
            $insert = $db->prepare('INSERT INTO page_sections (page_id, section_type, label, content_json, sort_order, is_enabled) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($sections as $index => $section) {
                $insert->execute([
                    $pageId, trim((string)$section['type']), trim((string)$section['label']),
                    json_encode($section['content'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    filter_var($section['sortOrder'] ?? $index, FILTER_VALIDATE_INT) ?: 0,
                    array_key_exists('enabled', $section) && !filter_var($section['enabled'], FILTER_VALIDATE_BOOLEAN) ? 0 : 1,
                ]);
            }
            self::audit($db, $admin, $action, 'page', $pageId);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::flash('Page and sections saved.');
        Response::redirect('/admin?view=pages&edit=' . $pageId);
    }

    public static function uploadMedia(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $file = $request->files['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) self::fail('Choose a valid photo or video file to upload.');
        $maxBytes = max(1, (int)(getenv('UPLOAD_MAX_BYTES') ?: 5242880));
        if ((int)$file['size'] > $maxBytes) self::fail('Media file exceeds the configured upload size limit.');
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file((string)$file['tmp_name']);
        $imageExtensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        $videoExtensions = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];
        if (isset($imageExtensions[$mime])) {
            $extension = $imageExtensions[$mime];
            $image = @getimagesize((string)$file['tmp_name']);
            if ($image === false) self::fail('The uploaded image file is invalid.');
            $width = (int)$image[0];
            $height = (int)$image[1];
        } elseif (isset($videoExtensions[$mime])) {
            $extension = $videoExtensions[$mime];
            $width = null;
            $height = null;
        } else {
            self::fail('Only valid JPEG, PNG, WebP, GIF, MP4, or WebM media files are allowed.');
        }

        $directory = dirname(__DIR__, 2) . '/public/uploads';
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) self::fail('Could not create the media upload directory.');
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $target = $directory . '/' . $filename;
        if (!move_uploaded_file((string)$file['tmp_name'], $target)) self::fail('Could not store the uploaded media.');
        $db = Database::connection();
        try {
            $insert = $db->prepare('INSERT INTO media (storage_path, original_name, mime_type, file_size, width, height, alt_text, title) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $insert->execute([
                '/uploads/' . $filename, mb_substr(basename((string)$file['name']), 0, 255), $mime,
                (int)$file['size'], $width, $height,
                self::nullableText($request->body['altText'] ?? '', 255),
                self::nullableText($request->body['title'] ?? '', 255),
            ]);
            self::audit($db, $admin, 'media.uploaded', 'media', (int)$db->lastInsertId());
        } catch (\Throwable $error) {
            if (is_file($target) && !unlink($target)) error_log('Unable to remove uploaded image after database failure: ' . $target);
            throw $error;
        }
        self::flash('Media uploaded.');
        Response::redirect('/admin?view=media');
    }

    public static function saveMedia(Request $request, array $params): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) self::fail('Invalid media item.');
        $db = Database::connection();
        $check = $db->prepare('SELECT id FROM media WHERE id = ?');
        $check->execute([$id]);
        if (!$check->fetchColumn()) self::fail('Media item not found.');
        $update = $db->prepare('UPDATE media SET title = ?, alt_text = ? WHERE id = ?');
        $update->execute([
            self::nullableText($request->body['title'] ?? '', 255),
            self::nullableText($request->body['altText'] ?? '', 255),
            $id,
        ]);
        self::audit($db, $admin, 'media.updated', 'media', $id);
        self::flash('Media details saved.');
        Response::redirect('/admin?view=media');
    }

    public static function deleteMedia(Request $request, array $params): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $routeId = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $bodyId = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        if ($routeId === false || $routeId < 1 || $bodyId !== $routeId) self::fail('Invalid media item.');
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $query = $db->prepare('SELECT storage_path FROM media WHERE id = ? FOR UPDATE');
            $query->execute([$routeId]);
            $storagePath = $query->fetchColumn();
            if ($storagePath === false) {
                $db->rollBack();
                self::fail('Media item not found.');
            }
            $filename = basename((string)$storagePath);
            if (!preg_match('#^/uploads/[A-Za-z0-9._-]+$#', (string)$storagePath) || $filename === '.' || $filename === '..') {
                $db->rollBack();
                self::fail('This media file is outside the managed uploads directory and cannot be deleted here.');
            }
            if (self::mediaFileIsReferenced($db, $filename)) {
                $db->rollBack();
                self::fail('This image is in use. Remove it from products, pages, posts, categories, or menus before deleting it.');
            }
            $db->prepare('DELETE FROM media WHERE id = ?')->execute([$routeId]);
            self::audit($db, $admin, 'media.deleted', 'media', (int)$routeId);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }

        $uploadDirectory = realpath(dirname(__DIR__, 2) . '/public/uploads');
        $filePath = $uploadDirectory === false ? null : $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
        $realFilePath = $filePath === null ? false : realpath($filePath);
        if ($filePath !== null && is_link($filePath)) {
            if (!unlink($filePath)) self::flash('Media record deleted, but its upload link could not be removed.', 'error');
            else self::flash('Media item deleted.');
        } elseif ($realFilePath !== false && dirname($realFilePath) !== $uploadDirectory) {
            self::flash('Media record deleted, but its file could not be safely removed. Check the uploads directory.', 'error');
        } elseif ($filePath !== null && is_file($filePath) && !unlink($filePath)) {
            self::flash('Media record deleted, but its file could not be removed. Check file permissions.', 'error');
        } else {
            self::flash('Media item deleted.');
        }
        Response::redirect('/admin?view=media');
    }

    public static function saveSettings(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin']);
        self::verifyCsrf($request);
        $name = trim((string)($request->body['name'] ?? ''));
        $currency = strtoupper(trim((string)($request->body['currency'] ?? '')));
        $country = strtoupper(trim((string)($request->body['country'] ?? '')));
        $whatsapp = preg_replace('/[^0-9]/', '', (string)($request->body['whatsapp'] ?? ''));
        if ($name === '' || mb_strlen($name) > 160 || !preg_match('/^[A-Z]{3}$/', $currency)
            || !preg_match('/^[A-Z]{2}$/', $country) || strlen($whatsapp) < 8 || strlen($whatsapp) > 15) {
            self::fail('Enter a store name, 3-letter currency, 2-letter country, and valid WhatsApp number.');
        }
        $db = Database::connection();
        $value = json_encode(['name' => $name, 'currency' => $currency, 'country' => $country, 'whatsapp' => $whatsapp], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $statement = $db->prepare('INSERT INTO website_settings (setting_key, setting_value, is_public) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_public = 1');
        $statement->execute(['store_profile', $value]);
        self::audit($db, $admin, 'settings.updated', 'website_settings', null);
        self::flash('Store settings saved.');
        Response::redirect('/admin?view=settings');
    }

    private static function overviewView(): string
    {
        $db = Database::connection();
        $metrics = [
            'Products' => (int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn(),
            'Published products' => (int)$db->query("SELECT COUNT(*) FROM products WHERE status = 'published'")->fetchColumn(),
            'Draft products' => (int)$db->query("SELECT COUNT(*) FROM products WHERE status = 'draft'")->fetchColumn(),
            'Pages' => (int)$db->query('SELECT COUNT(*) FROM pages')->fetchColumn(),
            'Posts' => (int)$db->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
            'Open bookings' => (int)$db->query("SELECT COUNT(*) FROM bookings WHERE status = 'pending'")->fetchColumn(),
        ];
        $cards = '';
        foreach ($metrics as $label => $value) $cards .= '<article class="metric"><span>' . self::e($label) . '</span><strong>' . number_format($value) . '</strong></article>';
        $recent = $db->query("SELECT content_type, id, title, status, updated_at FROM (SELECT 'Page' AS content_type, id, title, status, updated_at FROM pages UNION ALL SELECT 'Post' AS content_type, id, title, status, updated_at FROM posts) AS recent_content ORDER BY updated_at DESC LIMIT 8")->fetchAll();
        $rows = '';
        foreach ($recent as $item) {
            $view = $item['content_type'] === 'Page' ? 'pages' : 'posts';
            $rows .= '<tr><td>' . self::e($item['content_type']) . '</td><td>' . self::e($item['title']) . '</td><td>' . self::e($item['status']) . '</td><td><a href="' . Response::url('/admin?view=' . $view . '&edit=' . (int)$item['id']) . '">Edit</a></td></tr>';
        }
        $actions = '<section class="panel"><h2>Quick actions</h2><div class="quick-actions"><a class="button" href="' . Response::url('/admin?view=products&new=1') . '">Add product</a><a class="button" href="' . Response::url('/admin?view=pages&new=1') . '">Add page</a><a class="button" href="' . Response::url('/admin?view=posts&new=1') . '">Write post</a><a class="button secondary" href="' . Response::url('/admin?view=media') . '">Upload media</a></div></section>';
        $recentPanel = '<section class="panel"><h2>Recently updated</h2><div class="table-wrap"><table><thead><tr><th>Type</th><th>Title</th><th>Status</th><th></th></tr></thead><tbody>' . ($rows ?: '<tr><td class="empty" colspan="4">No recent content.</td></tr>') . '</tbody></table></div></section>';
        return '<section class="metric-grid">' . $cards . '</section><div class="dashboard-columns">' . $actions . $recentPanel . '</div>';
    }

    private static function productsView(array $admin, bool $categoryOnly = false): string
    {
        self::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $categories = $db->query('SELECT id, name, slug, image_url FROM categories ORDER BY name')->fetchAll();
        $media = $db->query("SELECT storage_path, original_name, title FROM media WHERE mime_type LIKE 'image/%' ORDER BY created_at DESC LIMIT 500")->fetchAll();
        $attributeOptions = self::productAttributeOptions($db);
        $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
        $isEditor = (bool)$editId || isset($_GET['new']);
        $product = null;
        if ($editId) {
            $query = $db->prepare('SELECT * FROM products WHERE id = ?');
            $query->execute([$editId]);
            $product = $query->fetch();
            if (!$product) self::fail('Product not found.');
            $links = $db->prepare('SELECT category_id FROM product_categories WHERE product_id = ?');
            $links->execute([$editId]);
            $product['category_ids'] = array_map('intval', $links->fetchAll(PDO::FETCH_COLUMN));
        }
        $product ??= ['id' => '', 'name' => '', 'slug' => '', 'sku' => '', 'short_description' => '', 'description' => '', 'price' => '', 'sale_price' => '', 'stock' => 0, 'material' => '', 'thakur_type' => '', 'size' => '', 'color' => '', 'image_url' => '', 'status' => 'draft', 'is_featured' => 0, 'is_bestseller' => 0, 'is_new_arrival' => 0, 'is_combo' => 0, 'seo_title' => '', 'meta_description' => '', 'canonical_url' => '', 'noindex' => 0, 'category_ids' => []];
        $productVariations = [];
        if ($product['id']) {
            $variationQuery = $db->prepare('SELECT sku, color, material, size, price, sale_price, image_url, stock FROM product_variations WHERE product_id = ? ORDER BY price, id');
            $variationQuery->execute([$product['id']]);
            $productVariations = $variationQuery->fetchAll();
        }
        $editCategoryId = filter_var($_GET['category'] ?? null, FILTER_VALIDATE_INT);
        $editCategory = null;
        if ($editCategoryId) {
            $query = $db->prepare('SELECT * FROM categories WHERE id = ?');
            $query->execute([$editCategoryId]);
            $editCategory = $query->fetch();
            if (!$editCategory) self::fail('Category not found.');
        }
        $editCategory ??= ['id' => '', 'name' => '', 'slug' => '', 'description' => '', 'image_url' => '', 'banner_image_url' => ''];
        $fields = [
            self::input('Product name', 'name', $product['name'], true),
            self::input('Slug', 'slug', $product['slug'], true),
            self::input('SKU', 'sku', $product['sku'] ?? ''),
            self::input('Price', 'price', $product['price'], true, 'number', 'min="0" step="0.01"'),
            self::input('Sale price', 'salePrice', $product['sale_price'] ?? '', false, 'number', 'min="0" step="0.01"'),
            self::input('Stock', 'stock', $product['stock'], false, 'number', 'min="0" step="1"'),
            self::attributeSelect('Material', 'material', $product['material'] ?? '', $attributeOptions['material']),
            self::input('Thakur / dress type', 'thakurType', $product['thakur_type'] ?? ''),
            self::attributeSelect('Size', 'size', $product['size'] ?? '', $attributeOptions['size']),
            self::attributeSelect('Color', 'color', $product['color'] ?? '', $attributeOptions['color']),
            CmsAdminController::mediaPicker('Product image', 'image', $product['image_url'] ?? '', $media),
            self::textarea('Short description', 'shortDescription', $product['short_description'] ?? ''),
            self::textarea('Description', 'description', $product['description'] ?? ''),
        ];
        $categoryChecks = '';
        foreach ($categories as $category) {
            $checked = in_array((int)$category['id'], $product['category_ids'], true) ? ' checked' : '';
            $categoryChecks .= '<label class="check">' . (!empty($category['image_url']) ? '<img class="tiny-preview" src="' . self::e(self::categoryImageUrl($category['image_url'])) . '" alt="">' : '') . '<input type="checkbox" name="categories[]" value="' . (int)$category['id'] . '"' . $checked . '> ' . self::e($category['name']) . '</label>';
        }
        $statusOptions = self::options(self::PRODUCT_STATUSES, (string)$product['status']);
        $checks = self::check('featured', 'Featured', $product['is_featured'])
            . self::check('bestseller', 'Bestseller', $product['is_bestseller'])
            . self::check('newArrival', 'New arrival', $product['is_new_arrival'])
            . self::check('combo', 'Combo', $product['is_combo']);
        $csrf = self::csrf();
        $variationEditor = self::productVariationsEditor($productVariations, $attributeOptions, $media);
        $form = '<section class="panel"><h2>' . ($product['id'] ? 'Edit product' : 'Add product') . '</h2><form method="post" action="' . Response::url('/admin/products') . '"><input type="hidden" name="_csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . self::e((string)$product['id']) . '"><div class="form-grid">' . implode('', $fields) . self::select('Status', 'status', $statusOptions) . '</div>' . $variationEditor . '<fieldset><legend>Categories</legend>' . ($categoryChecks ?: '<p class="muted">Add a category below first.</p>') . '</fieldset><fieldset><legend>Storefront flags</legend>' . $checks . '</fieldset><details class="seo-panel"><summary>SEO settings</summary><div class="form-grid">' . self::input('SEO title', 'seoTitle', $product['seo_title'] ?? '') . self::input('Meta description', 'metaDescription', $product['meta_description'] ?? '') . self::input('Canonical URL', 'canonicalUrl', $product['canonical_url'] ?? '') . self::check('noindex', 'Hide from search engines', $product['noindex'] ?? 0) . '</div></details><button class="button" type="submit">Save product</button> <a class="button secondary" href="' . Response::url('/admin?view=products') . '">Cancel</a></form>' . ($product['id'] ? self::deleteForm('/admin/products/delete', (int)$product['id'], 'Delete product "' . $product['name'] . '"? Its images, variations, and category links will be removed. Saved order details are retained.') : '') . '</section>';
        $rows = '';
        $products = $db->query('SELECT id, name, slug, sku, price, stock, status, updated_at FROM products ORDER BY updated_at DESC LIMIT 200')->fetchAll();
        foreach ($products as $row) {
            $rows .= '<tr><td>' . self::e($row['name']) . '<small>' . self::e($row['slug']) . '</small></td><td>' . self::e((string)$row['sku']) . '</td><td>₹' . number_format((float)$row['price'], 2) . '</td><td>' . (int)$row['stock'] . '</td><td>' . self::e($row['status']) . '</td><td><a href="' . Response::url('/admin?view=products&edit=' . (int)$row['id']) . '">Edit</a> · ' . self::deleteForm('/admin/products/delete', (int)$row['id'], 'Delete product "' . $row['name'] . '"? Its images, variations, and category links will be removed. Saved order details are retained.') . '</td></tr>';
        }
        $table = '<section class="panel list-screen"><div class="panel-heading"><div><h2>Products</h2><p class="muted">Manage your catalog and product visibility.</p></div><a class="button" href="' . Response::url('/admin?view=products&new=1') . '">Add New Product</a></div><div class="table-wrap"><table><thead><tr><th>Name</th><th>SKU</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody>' . ($rows ?: '<tr><td class="empty" colspan="6">No products yet.</td></tr>') . '</tbody></table></div></section>';
        $categoryRows = '';
        foreach ($categories as $category) {
            $categoryRows .= '<span class="category-item"><a class="button secondary" href="' . self::e(Response::url('/admin?view=categories&category=' . (int)$category['id'])) . '">Edit</a><span class="tag">' . (!empty($category['image_url']) ? '<img class="tiny-preview" src="' . self::e(self::categoryImageUrl($category['image_url'])) . '" alt="">' : '') . self::e($category['name']) . ' · ' . self::e($category['slug']) . '</span>'
                . self::deleteForm('/admin/categories/delete', (int)$category['id'], 'Delete category "' . $category['name'] . '"? Its products will remain, but their category assignment will be removed.') . '</span>';
        }
        $categoryForm = '<section class="panel"><h2>' . ($editCategory['id'] ? 'Edit category' : 'Categories') . '</h2><form method="post" action="' . Response::url('/admin/categories') . '"><input type="hidden" name="_csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . self::e((string)$editCategory['id']) . '"><div class="form-grid">' . self::input('Category name', 'name', $editCategory['name'], true) . self::input('Slug (optional)', 'slug', $editCategory['slug']) . self::input('Description', 'description', $editCategory['description'] ?? '') . CmsAdminController::mediaPicker('Category card image', 'image', $editCategory['image_url'] ?? '', $media) . CmsAdminController::mediaPicker('Category banner image', 'bannerImage', $editCategory['banner_image_url'] ?? '', $media) . '</div><button class="button" type="submit">' . ($editCategory['id'] ? 'Save category' : 'Add category') . '</button>'         . ($editCategory['id'] ? ' <a class="button secondary" href="' . Response::url('/admin?view=categories') . '">Cancel</a>' : '') . '</form>' . ($editCategory['id'] ? '' : '<div class="tags">' . ($categoryRows ?: '<span class="muted">No categories yet.</span>') . '</div>') . '</section>';
        if ($editCategoryId || $categoryOnly) return $categoryForm;
        return $isEditor ? $form : $table . $categoryForm;
    }

    private static function productOptionsView(): string
    {
        self::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $types = ['color' => 'Color', 'material' => 'Material', 'size' => 'Size'];
        $typeOptions = '';
        foreach ($types as $key => $label) $typeOptions .= '<option value="' . $key . '">' . $label . '</option>';
        $rows = $db->query('SELECT id, attribute_type, option_value, sort_order FROM product_attribute_options ORDER BY attribute_type, sort_order, option_value')->fetchAll();
        $htmlRows = '';
        foreach ($rows as $row) {
            $selectedType = self::options(array_keys($types), (string)$row['attribute_type']);
            $edit = '<form class="inline-form" method="post" action="' . Response::url('/admin/product-options') . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '"><input type="hidden" name="id" value="' . (int)$row['id'] . '">' . self::select('Type', 'attributeType', $selectedType) . self::input('Option', 'optionValue', $row['option_value'], true) . self::input('Sort order', 'sortOrder', $row['sort_order'], false, 'number', 'min="0" step="1"') . '<button class="button" type="submit">Save</button></form>';
            $htmlRows .= '<tr><td>' . self::e(ucfirst((string)$row['attribute_type'])) . '</td><td>' . self::e((string)$row['option_value']) . '</td><td>' . $edit . '</td><td>' . self::deleteForm('/admin/product-options/delete', (int)$row['id'], 'Delete this option? Options assigned to products or variations cannot be deleted.') . '</td></tr>';
        }
        return '<section class="panel"><h2>Add product option</h2><p class="muted">Options added here appear in product and variation dropdowns.</p><form method="post" action="' . Response::url('/admin/product-options') . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '"><div class="form-grid">' . self::select('Attribute', 'attributeType', $typeOptions) . self::input('Option name', 'optionValue', '', true) . self::input('Sort order', 'sortOrder', '0', false, 'number', 'min="0" step="1"') . '</div><button class="button" type="submit">Add option</button></form></section>'
            . '<section class="panel"><h2>Manage color, material and size options</h2><div class="table-wrap"><table><thead><tr><th>Attribute</th><th>Current value</th><th>Edit</th><th></th></tr></thead><tbody>' . ($htmlRows ?: '<tr><td class="empty" colspan="4">No options yet.</td></tr>') . '</tbody></table></div></section>';
    }

    public static function saveProductOption(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $rawId = (string)($request->body['id'] ?? '');
        $id = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT);
        $type = (string)($request->body['attributeType'] ?? '');
        $value = trim((string)($request->body['optionValue'] ?? ''));
        $sortOrder = filter_var($request->body['sortOrder'] ?? 0, FILTER_VALIDATE_INT);
        if (($rawId !== '' && ($id === false || $id < 1)) || !in_array($type, ['color', 'material', 'size'], true)
            || $value === '' || mb_strlen($value) > 120 || $sortOrder === false || $sortOrder < 0) {
            self::fail('Enter a valid product option, type and sort order.');
        }
        $db = Database::connection();
        $duplicate = $db->prepare('SELECT id FROM product_attribute_options WHERE attribute_type = ? AND option_value = ? AND id <> ? LIMIT 1');
        $duplicate->execute([$type, $value, $id ?: 0]);
        if ($duplicate->fetchColumn()) self::fail('That option already exists for this attribute.');
        if ($id) {
            $oldQuery = $db->prepare('SELECT attribute_type, option_value FROM product_attribute_options WHERE id = ?');
            $oldQuery->execute([$id]);
            $oldOption = $oldQuery->fetch();
            if (!$oldOption) self::fail('Product option not found.');
            $columnByType = ['color' => 'color', 'material' => 'material', 'size' => 'size'];
            $oldColumn = $columnByType[$oldOption['attribute_type']];
            if ($oldOption['attribute_type'] !== $type) {
                $used = $db->prepare("SELECT 1 FROM products WHERE `$oldColumn` = ? UNION ALL SELECT 1 FROM product_variations WHERE `$oldColumn` = ? LIMIT 1");
                $used->execute([$oldOption['option_value'], $oldOption['option_value']]);
                if ($used->fetchColumn()) self::fail('Remove this option from its products before changing its attribute type.');
            }
            $db->beginTransaction();
            try {
                if ($oldOption['option_value'] !== $value && $oldOption['attribute_type'] === $type) {
                    $db->prepare("UPDATE products SET `$oldColumn` = ? WHERE `$oldColumn` = ?")->execute([$value, $oldOption['option_value']]);
                    $db->prepare("UPDATE product_variations SET `$oldColumn` = ? WHERE `$oldColumn` = ?")->execute([$value, $oldOption['option_value']]);
                }
                $update = $db->prepare('UPDATE product_attribute_options SET attribute_type = ?, option_value = ?, sort_order = ? WHERE id = ?');
                $update->execute([$type, $value, $sortOrder, $id]);
                $db->commit();
            } catch (\Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
            self::audit($db, $admin, 'product_option.updated', 'product_attribute_option', $id);
        } else {
            $insert = $db->prepare('INSERT INTO product_attribute_options (attribute_type, option_value, sort_order) VALUES (?, ?, ?)');
            $insert->execute([$type, $value, $sortOrder]);
            self::audit($db, $admin, 'product_option.created', 'product_attribute_option', (int)$db->lastInsertId());
        }
        self::flash('Product option saved.');
        Response::redirect('/admin?view=product-options');
    }

    public static function deleteProductOption(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $id = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) self::fail('Invalid product option.');
        $db = Database::connection();
        $query = $db->prepare('SELECT attribute_type, option_value FROM product_attribute_options WHERE id = ?');
        $query->execute([$id]);
        $option = $query->fetch();
        if (!$option) self::fail('Product option not found.');
        $column = match ($option['attribute_type']) {
            'color' => 'color',
            'material' => 'material',
            'size' => 'size',
            default => null,
        };
        if ($column === null) self::fail('Invalid product attribute.');
        $productUse = $db->prepare("SELECT 1 FROM products WHERE `$column` = ? LIMIT 1");
        $productUse->execute([$option['option_value']]);
        $variationUse = $db->prepare("SELECT 1 FROM product_variations WHERE `$column` = ? LIMIT 1");
        $variationUse->execute([$option['option_value']]);
        if ($productUse->fetchColumn() || $variationUse->fetchColumn()) self::fail('This option is used by a product or variation. Update those products before deleting it.');
        $db->prepare('DELETE FROM product_attribute_options WHERE id = ?')->execute([$id]);
        self::audit($db, $admin, 'product_option.deleted', 'product_attribute_option', $id);
        self::flash('Product option deleted.');
        Response::redirect('/admin?view=product-options');
    }

    private static function productAttributeOptions(PDO $db): array
    {
        $options = ['color' => [], 'material' => [], 'size' => []];
        $rows = $db->query('SELECT attribute_type, option_value FROM product_attribute_options WHERE is_active = 1 ORDER BY sort_order, option_value')->fetchAll();
        foreach ($rows as $row) $options[$row['attribute_type']][] = (string)$row['option_value'];
        return $options;
    }

    private static function productOptionValue(PDO $db, string $type, mixed $raw): ?string
    {
        $value = self::nullableText($raw, 120);
        if ($value === null) return null;
        $query = $db->prepare('SELECT 1 FROM product_attribute_options WHERE attribute_type = ? AND option_value = ? AND is_active = 1 LIMIT 1');
        $query->execute([$type, $value]);
        if (!$query->fetchColumn()) self::fail('Choose a valid ' . $type . ' from Product options.');
        return $value;
    }

    private static function attributeSelect(string $label, string $name, mixed $selected, array $values): string
    {
        $current = (string)$selected;
        $html = '<option value="">Select ' . self::e(strtolower($label)) . '</option>';
        if ($current !== '' && !in_array($current, $values, true)) $html .= '<option value="' . self::e($current) . '" selected>' . self::e($current) . ' (existing)</option>';
        foreach ($values as $value) $html .= '<option value="' . self::e($value) . '"' . ($current === $value ? ' selected' : '') . '>' . self::e($value) . '</option>';
        return self::select($label, $name, $html);
    }

    private static function productVariationsEditor(array $variations, array $options, array $media): string
    {
        $rows = '';
        foreach ($variations as $index => $variation) $rows .= self::productVariationRow((string)$index, $variation, $options, $media);
        $template = self::productVariationRow('__ROW__', [], $options, $media);
        return '<fieldset data-product-variations><legend>Product variations</legend><p class="muted">Add each available color/material/size combination with its own price, stock and image. If no rows are added, the main product values are used.</p><div data-variation-list>' . $rows . '</div><button class="button secondary" type="button" data-add-product-variation>Add variation</button><template data-product-variation-template>' . $template . '</template></fieldset>';
    }

    private static function productVariationRow(string $index, array $variation, array $options, array $media): string
    {
        $prefix = 'variations[' . $index . ']';
        $image = '';
        $imageOptions = '<option value="">Use main product image</option>';
        foreach ($media as $item) {
            $url = self::homepageMediaUrl((string)$item['storage_path']);
            $selected = ($variation['image_url'] ?? '') === $url || ($variation['image_url'] ?? '') === $item['storage_path'] ? ' selected' : '';
            $label = (string)($item['title'] ?: $item['original_name']);
            $imageOptions .= '<option value="' . self::e($url) . '"' . $selected . '>' . self::e($label) . '</option>';
        }
        if (!empty($variation['image_url']) && !str_contains($imageOptions, 'value="' . self::e((string)$variation['image_url']) . '"')) {
            $imageOptions .= '<option value="' . self::e((string)$variation['image_url']) . '" selected>Current image</option>';
        }
        $image = self::select('Variation image', $prefix . '[image]', $imageOptions);
        return '<fieldset data-product-variation><legend>Variation</legend><div class="form-grid">'
            . self::input('Variation SKU', $prefix . '[sku]', $variation['sku'] ?? '')
            . self::attributeSelect('Color', $prefix . '[color]', $variation['color'] ?? '', $options['color'])
            . self::attributeSelect('Material', $prefix . '[material]', $variation['material'] ?? '', $options['material'])
            . self::attributeSelect('Size', $prefix . '[size]', $variation['size'] ?? '', $options['size'])
            . self::input('Price', $prefix . '[price]', $variation['price'] ?? '', false, 'number', 'min="0" step="0.01"')
            . self::input('Sale price', $prefix . '[salePrice]', $variation['sale_price'] ?? '', false, 'number', 'min="0" step="0.01"')
            . self::input('Stock', $prefix . '[stock]', $variation['stock'] ?? 0, false, 'number', 'min="0" step="1"')
            . $image
            . '</div><button class="button danger" type="button" data-remove-product-variation>Remove variation</button></fieldset>';
    }

    private static function paymentsView(): string
    {
        self::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $query = $db->prepare('SELECT setting_value FROM website_settings WHERE setting_key = ? LIMIT 1');
        $query->execute(['product_payments']);
        $saved = json_decode((string)($query->fetchColumn() ?: '{}'), true);
        $saved = is_array($saved) ? $saved : [];
        $media = $db->query("SELECT storage_path, original_name, title, mime_type FROM media WHERE mime_type LIKE 'image/%' ORDER BY created_at DESC LIMIT 500")->fetchAll();
        $bookingEnabled = (bool)($saved['bookingEnabled'] ?? true);
        $bookingAmount = (string)($saved['bookingAmount'] ?? '1');
        $fullPaymentEnabled = (bool)($saved['fullPaymentEnabled'] ?? true);
        $qrImage = (string)($saved['qrImage'] ?? '');
        $qrOptions = '<option value="">Choose a QR image from Media Library</option>';
        foreach ($media as $item) {
            $url = self::homepageMediaUrl((string)$item['storage_path']);
            $selected = $qrImage === $url || $qrImage === (string)$item['storage_path'] ? ' selected' : '';
            $qrOptions .= '<option value="' . self::e($url) . '"' . $selected . '>' . self::e((string)($item['title'] ?: $item['original_name'])) . '</option>';
        }
        $qrPreview = $qrImage === '' ? '<img data-payment-qr-preview alt="QR preview" hidden style="max-width:200px;max-height:200px">' : '<img data-payment-qr-preview src="' . self::e(preg_match('#^https?://#i', $qrImage) ? $qrImage : self::homepageMediaUrl($qrImage)) . '" alt="QR preview" style="max-width:200px;max-height:200px">';
        return '<section class="panel"><h2>Product payment settings</h2><p class="muted">Upload your static UPI merchant QR in Media Library, then select it here. The selected variation price or booking amount is shown beside the QR; customers must enter that amount in their UPI app and submit the transaction reference. A static QR cannot automatically confirm payments. On product pages, Book via WhatsApp uses this same booking setting: when enabled, customers submit the booking payment reference before continuing to WhatsApp; when disabled, a free booking is recorded before opening WhatsApp. Confirmed deposits are credited toward a later full payment for the same customer and variation.</p><form method="post" action="' . Response::url('/admin/payments') . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '"><div class="form-grid">'
            . self::input('Booking amount (₹)', 'bookingAmount', $bookingAmount, true, 'number', 'min="0.01" max="100000" step="0.01"')
            . '<label class="field">Store UPI QR image<input name="qrImage" value="' . self::e($qrImage) . '" placeholder="Upload to Media Library and choose below"><select data-payment-qr-picker>' . $qrOptions . '</select>' . $qrPreview . '<a href="' . Response::url('/admin?view=media') . '">Upload or manage QR image in Media Library</a></label>'
            . '</div><div class="quick-actions">'
            . self::check('bookingEnabled', 'Enable booking payment', $bookingEnabled)
            . self::check('fullPaymentEnabled', 'Enable full payment', $fullPaymentEnabled)
            . '</div><button class="button" type="submit">Save payment settings</button></form></section>';
    }

    public static function saveProductPayments(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $amount = filter_var($request->body['bookingAmount'] ?? null, FILTER_VALIDATE_FLOAT);
        $qrImage = CmsAdminController::safeUrlValue($request->body['qrImage'] ?? '', 1000);
        $bookingEnabled = !empty($request->body['bookingEnabled']);
        $fullPaymentEnabled = !empty($request->body['fullPaymentEnabled']);
        if ($amount === false || $amount <= 0 || $amount > 100000) self::fail('Booking amount must be greater than ₹0 and no more than ₹100,000.');
        if (($bookingEnabled || $fullPaymentEnabled) && $qrImage === null) self::fail('Upload or select your store QR before enabling product payments.');
        $settings = [
            'bookingEnabled' => $bookingEnabled,
            'bookingAmount' => round((float)$amount, 2),
            'fullPaymentEnabled' => $fullPaymentEnabled,
            'qrImage' => $qrImage ?? '',
        ];
        $db = Database::connection();
        $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $query = $db->prepare('INSERT INTO website_settings (setting_key, setting_value, is_public) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_public = 1');
        $query->execute(['product_payments', $json]);
        self::audit($db, $admin, 'product_payments.updated', 'website_settings', 'product_payments');
        self::flash('Product payment settings saved.');
        Response::redirect('/admin?view=payments');
    }

    public static function updateProductBooking(Request $request): never
    {
        $admin = self::requireAdmin(['master_admin', 'content_admin']);
        self::verifyCsrf($request);
        $id = filter_var($request->body['id'] ?? null, FILTER_VALIDATE_INT);
        $newStatus = (string)($request->body['status'] ?? '');
        $allowedStatuses = ['awaiting_payment', 'awaiting_review', 'confirmed', 'rejected', 'cancelled'];
        if ($id === false || $id < 1 || !in_array($newStatus, $allowedStatuses, true)) self::fail('Invalid product booking or payment status.');

        $db = Database::connection();
        $db->beginTransaction();
        try {
            $query = $db->prepare('SELECT product_id, variation_id, payment_reference, payment_status, payment_type, adjusted_booking_id FROM product_bookings WHERE id = ? LIMIT 1 FOR UPDATE');
            $query->execute([$id]);
            $booking = $query->fetch();
            if (!$booking) {
                $db->rollBack();
                self::fail('Product booking not found.');
            }
            $oldStatus = (string)$booking['payment_status'];
            if ($oldStatus === 'confirmed' && $newStatus !== 'cancelled') {
                $db->rollBack();
                self::fail('A confirmed booking can only be cancelled.');
            }
            if ($newStatus === 'confirmed') {
                if ($oldStatus !== 'awaiting_review' || empty($booking['payment_reference'])) {
                    $db->rollBack();
                    self::fail('Verify a submitted transaction reference before confirming this booking.');
                }
                if ($booking['adjusted_booking_id'] !== null) {
                    $depositQuery = $db->prepare("SELECT payment_status, payment_type FROM product_bookings WHERE id = ? LIMIT 1 FOR UPDATE");
                    $depositQuery->execute([$booking['adjusted_booking_id']]);
                    $deposit = $depositQuery->fetch();
                    if (!$deposit || $deposit['payment_status'] !== 'confirmed' || $deposit['payment_type'] !== 'booking') {
                        $db->rollBack();
                        self::fail('The confirmed booking deposit linked to this payment is no longer available.');
                    }
                    $alreadyApplied = $db->prepare("SELECT id FROM product_bookings WHERE adjusted_booking_id = ? AND payment_status = 'confirmed' AND id <> ? LIMIT 1");
                    $alreadyApplied->execute([$booking['adjusted_booking_id'], $id]);
                    if ($alreadyApplied->fetchColumn()) {
                        $db->rollBack();
                        self::fail('This booking deposit has already been applied to another confirmed payment.');
                    }
                } else {
                    if ($booking['variation_id'] !== null) {
                        $stock = $db->prepare('UPDATE product_variations SET stock = stock - 1 WHERE id = ? AND product_id = ? AND is_active = 1 AND stock > 0');
                        $stock->execute([$booking['variation_id'], $booking['product_id']]);
                    } elseif ($booking['product_id'] !== null) {
                        $stock = $db->prepare('UPDATE products SET stock = stock - 1 WHERE id = ? AND stock > 0');
                        $stock->execute([$booking['product_id']]);
                    } else {
                        $db->rollBack();
                        self::fail('The product was deleted; this booking cannot be confirmed.');
                    }
                    if ($stock->rowCount() !== 1) {
                        $db->rollBack();
                        self::fail('There is no stock left for this product variation.');
                    }
                }
            } elseif ($oldStatus === 'confirmed' && $newStatus === 'cancelled') {
                if ($booking['payment_type'] === 'booking') {
                    $appliedQuery = $db->prepare("SELECT id FROM product_bookings WHERE adjusted_booking_id = ? AND payment_status <> 'cancelled' LIMIT 1 FOR UPDATE");
                    $appliedQuery->execute([$id]);
                    if ($appliedQuery->fetchColumn()) {
                        $db->rollBack();
                        self::fail('Cancel the linked full-payment request first; this deposit is already in use.');
                    }
                }
                if ($booking['adjusted_booking_id'] === null) {
                    if ($booking['variation_id'] !== null) {
                        $db->prepare('UPDATE product_variations SET stock = stock + 1 WHERE id = ? AND product_id = ?')->execute([$booking['variation_id'], $booking['product_id']]);
                    } elseif ($booking['product_id'] !== null) {
                        $db->prepare('UPDATE products SET stock = stock + 1 WHERE id = ?')->execute([$booking['product_id']]);
                    }
                }
            }
            if ($newStatus === 'awaiting_review' && empty($booking['payment_reference'])) {
                $db->rollBack();
                self::fail('The customer must submit a payment reference before review.');
            }
            $db->prepare('UPDATE product_bookings SET payment_status = ? WHERE id = ?')->execute([$newStatus, $id]);
            self::audit($db, $admin, 'product_booking.status_updated', 'product_booking', $id);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        self::flash('Product booking payment status saved.');
        Response::redirect('/admin?view=bookings');
    }

    private static function bookingsView(): string
    {
        self::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $bookings = $db->query('SELECT id, customer_name, phone, booking_type, status, customer_note, created_at FROM bookings ORDER BY created_at DESC LIMIT 200')->fetchAll();
        $itemsQuery = $db->prepare('SELECT item_name, quantity, unit FROM booking_items WHERE booking_id = ? ORDER BY id');
        $rows = '';
        foreach ($bookings as $booking) {
            $itemsQuery->execute([$booking['id']]);
            $items = [];
            foreach ($itemsQuery->fetchAll() as $item) $items[] = self::e($item['item_name']) . ' — ' . self::e((string)$item['quantity']) . ' ' . self::e($item['unit']);
            $statusForm = '<form class="inline-form compact" method="post" action="' . Response::url('/admin/bookings/status') . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '"><input type="hidden" name="id" value="' . (int)$booking['id'] . '">' . self::select('Status', 'status', self::options(self::BOOKING_STATUSES, $booking['status'])) . '<button class="button" type="submit">Save</button></form>';
            $rows .= '<tr><td>#' . (int)$booking['id'] . ' ' . self::e($booking['customer_name']) . '<small>' . self::e($booking['phone']) . '</small><small>' . self::e($booking['booking_type']) . ' · ' . self::e($booking['created_at']) . '</small></td><td>' . implode('<br>', $items) . ($booking['customer_note'] ? '<small>' . nl2br(self::e($booking['customer_note'])) . '</small>' : '') . '</td><td>' . $statusForm . '</td></tr>';
        }
        $productBookings = $db->query('SELECT booking.id, booking.product_name, booking.product_slug, booking.sku_snapshot, booking.color, booking.material, booking.size, booking.unit_price, booking.payment_type, booking.adjusted_booking_id, booking.amount_due, booking.customer_name, booking.phone, booking.payment_reference, booking.payment_status, booking.created_at, deposit.amount_due AS deposit_amount FROM product_bookings AS booking LEFT JOIN product_bookings AS deposit ON deposit.id = booking.adjusted_booking_id ORDER BY booking.created_at DESC LIMIT 200')->fetchAll();
        $paymentRows = '';
        $paymentStatuses = ['awaiting_payment', 'awaiting_review', 'confirmed', 'rejected', 'cancelled'];
        foreach ($productBookings as $booking) {
            $variation = array_filter([
                $booking['color'] ? 'Color: ' . $booking['color'] : null,
                $booking['material'] ? 'Material: ' . $booking['material'] : null,
                $booking['size'] ? 'Size: ' . $booking['size'] : null,
                $booking['sku_snapshot'] ? 'SKU: ' . $booking['sku_snapshot'] : null,
            ]);
            $statusForm = '<form class="inline-form compact" method="post" action="' . Response::url('/admin/product-bookings/status') . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '"><input type="hidden" name="id" value="' . (int)$booking['id'] . '">' . self::select('Payment status', 'status', self::options($paymentStatuses, (string)$booking['payment_status'])) . '<button class="button" type="submit">Save</button></form>';
            $depositNote = $booking['adjusted_booking_id'] === null ? '' : '<small>Deposit applied: ₹' . number_format((float)$booking['deposit_amount'], 2) . ' from booking #' . (int)$booking['adjusted_booking_id'] . '</small>';
            $paymentRows .= '<tr><td>#' . (int)$booking['id'] . ' ' . self::e($booking['customer_name']) . '<small>' . self::e($booking['phone']) . '</small><small>' . self::e($booking['created_at']) . '</small></td><td>' . self::e((string)$booking['product_name']) . '<small>' . self::e(implode(' · ', $variation)) . '</small></td><td>₹' . number_format((float)$booking['amount_due'], 2) . ' (' . self::e((string)$booking['payment_type']) . ')<small>Price: ₹' . number_format((float)$booking['unit_price'], 2) . '</small>' . $depositNote . '<small>UTR: ' . self::e((string)($booking['payment_reference'] ?? 'Not submitted')) . '</small></td><td>' . $statusForm . '</td></tr>';
        }
        return '<section class="panel"><h2>Puja Fardo bookings</h2><div class="table-wrap"><table><thead><tr><th>Customer</th><th>Items / note</th><th>Status</th></tr></thead><tbody>' . ($rows ?: '<tr><td class="empty" colspan="3">No puja bookings yet.</td></tr>') . '</tbody></table></div></section>'
            . '<section class="panel"><h2>Product bookings and manual payment review</h2><p class="muted">Check the submitted UTR against your UPI/bank statement before setting a booking to Confirmed. Confirming reserves one item from stock.</p><div class="table-wrap"><table><thead><tr><th>Customer</th><th>Product / selected options</th><th>Amount / reference</th><th>Review status</th></tr></thead><tbody>' . ($paymentRows ?: '<tr><td class="empty" colspan="4">No product bookings yet.</td></tr>') . '</tbody></table></div></section>';
    }

    private static function pagesView(): string
    {
        self::requireAdmin(['master_admin', 'content_admin', 'seo_admin']);
        $db = Database::connection();
        $pages = $db->query('SELECT id, title, slug, status, updated_at FROM pages ORDER BY updated_at DESC LIMIT 200')->fetchAll();
        $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
        $page = null;
        $sections = [];
        if ($editId) {
            $query = $db->prepare('SELECT * FROM pages WHERE id = ?');
            $query->execute([$editId]);
            $page = $query->fetch();
            if (!$page) self::fail('Page not found.');
            $query = $db->prepare('SELECT section_type AS type, label, content_json AS content, sort_order AS sortOrder, is_enabled AS enabled FROM page_sections WHERE page_id = ? ORDER BY sort_order, id');
            $query->execute([$editId]);
            foreach ($query->fetchAll() as $section) {
                $section['content'] = json_decode((string)$section['content'], true) ?: [];
                $section['enabled'] = (bool)$section['enabled'];
                $sections[] = $section;
            }
        }
        $page ??= ['id' => '', 'title' => '', 'slug' => '', 'template' => 'default', 'status' => 'draft', 'publish_at' => null, 'featured_image' => '', 'seo_title' => '', 'meta_description' => '', 'canonical_url' => '', 'noindex' => 0, 'content_json' => '{}'];
        $contentValue = json_decode((string)($page['content_json'] ?? '{}'), true);
        $publishValue = $page['publish_at'] ? date('Y-m-d\TH:i', strtotime($page['publish_at'])) : '';
        $form = '<section class="panel"><h2>' . ($page['id'] ? 'Edit page' : 'Create page') . '</h2><form method="post" action="' . Response::url('/admin/pages/save') . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '"><input type="hidden" name="id" value="' . self::e((string)$page['id']) . '"><div class="form-grid">'
            . self::input('Title', 'title', $page['title'], true) . self::input('Slug', 'slug', $page['slug'], true)
            . self::input('Template', 'template', $page['template'], true)
            . self::select('Status', 'status', self::options(self::PAGE_STATUSES, $page['status']))
            . self::input('Publish at', 'publishAt', $publishValue, false, 'datetime-local')
            . self::input('Featured image URL', 'featuredImage', $page['featured_image'] ?? '')
            . self::input('SEO title', 'seoTitle', $page['seo_title'] ?? '')
            . self::input('Meta description', 'metaDescription', $page['meta_description'] ?? '')
            . self::input('Canonical URL', 'canonicalUrl', $page['canonical_url'] ?? '')
            . self::check('noindex', 'Hide from search engines', $page['noindex'])
            . '</div>' . self::textarea('Page content JSON', 'content', json_encode($contentValue ?: new \stdClass(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))
            . self::textarea('Sections JSON (array of type, label, content, sortOrder, enabled)', 'sections', json_encode($sections, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))
            . '<button class="button" type="submit">Save page</button> ' . ($page['id'] ? '<a class="button secondary" href="' . Response::url('/admin?view=pages') . '">Cancel</a>' : '') . '</form></section>';
        $rows = '';
        foreach ($pages as $item) $rows .= '<tr><td>' . self::e($item['title']) . '<small>/' . self::e($item['slug']) . '</small></td><td>' . self::e($item['status']) . '</td><td>' . self::e($item['updated_at']) . '</td><td><a href="' . Response::url('/admin?view=pages&edit=' . (int)$item['id']) . '">Edit</a></td></tr>';
        return $form . '<section class="panel"><h2>Pages</h2><div class="table-wrap"><table><thead><tr><th>Title</th><th>Status</th><th>Updated</th><th></th></tr></thead><tbody>' . ($rows ?: '<tr><td class="empty" colspan="4">No pages yet.</td></tr>') . '</tbody></table></div></section>';
    }

    private static function mediaView(): string
    {
        self::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $media = $db->query('SELECT id, storage_path, original_name, mime_type, file_size, width, height, alt_text, title, created_at FROM media ORDER BY created_at DESC LIMIT 200')->fetchAll();
        $form = '<section class="panel"><h2>Upload media</h2><form method="post" enctype="multipart/form-data" action="' . Response::url('/admin/media/upload') . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '"><div class="form-grid"><label class="field">Photo or video file<input required type="file" name="file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm"></label>' . self::input('Title', 'title', '') . self::input('Alt text', 'altText', '') . '</div><p class="muted">JPEG, PNG, WebP, GIF, MP4, or WebM; maximum ' . (int)(getenv('UPLOAD_MAX_BYTES') ?: 5242880) . ' bytes.</p><button class="button" type="submit">Upload</button></form></section>';
        $rows = '';
        foreach ($media as $item) {
            $url = Response::url($item['storage_path']);
            $isVideo = str_starts_with((string)$item['mime_type'], 'video/');
            $preview = $isVideo
                ? '<video src="' . self::e($url) . '" controls muted playsinline preload="metadata" style="width:140px;height:120px;object-fit:contain;border-radius:8px;background:#1a1a1a"></video>'
                : '<img src="' . self::e($url) . '" alt="' . self::e($item['alt_text'] ?? '') . '">';
            $dimensions = $item['width'] && $item['height'] ? ' · ' . (int)$item['width'] . '×' . (int)$item['height'] : '';
            $rows .= '<article class="media-card">' . $preview . '<div><strong>' . self::e($item['original_name']) . '</strong><small>' . self::e($item['mime_type']) . ' · ' . number_format((int)$item['file_size']) . ' bytes' . $dimensions . '</small><label class="field">Public media URL<input readonly value="' . self::e($url) . '"></label><form method="post" action="' . Response::url('/admin/media/' . (int)$item['id']) . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '">' . self::input('Title', 'title', $item['title'] ?? '') . self::input('Alt text', 'altText', $item['alt_text'] ?? '') . '<button class="button" type="submit">Save details</button></form>' . self::deleteForm('/admin/media/' . (int)$item['id'] . '/delete', (int)$item['id'], 'Delete this media? Files referenced by products, pages, posts, categories, menus, or homepage settings cannot be removed.') . '</div></article>';
        }
        return $form . '<section class="panel"><h2>Media library</h2><div class="media-grid">' . ($rows ?: '<p class="empty">No media uploaded yet.</p>') . '</div></section>';
    }

    private static function settingsView(array $admin): string
    {
        if ($admin['role'] !== 'master_admin') Response::html('Forbidden', 403);
        $query = Database::connection()->prepare('SELECT setting_value FROM website_settings WHERE setting_key = ? LIMIT 1');
        $query->execute(['store_profile']);
        $profile = json_decode((string)$query->fetchColumn(), true) ?: [];
        return '<section class="panel"><h2>Store profile</h2><form method="post" action="' . Response::url('/admin/settings') . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '"><div class="form-grid">'
            . self::input('Store name', 'name', $profile['name'] ?? '', true)
            . self::input('Currency (3-letter code)', 'currency', $profile['currency'] ?? 'INR', true)
            . self::input('Country (2-letter code)', 'country', $profile['country'] ?? 'IN', true)
            . self::input('WhatsApp number (country code + number)', 'whatsapp', $profile['whatsapp'] ?? '', true)
            . '</div><button class="button" type="submit">Save settings</button></form></section>';
    }

    public static function render(array $admin, string $active, string $title, string $content): never
    {
        $links = [
            'overview' => ['Overview', '/admin'],
            'products' => ['Products', '/admin?view=products'],
            'categories' => ['Product categories', '/admin?view=categories'],
            'bookings' => ['Bookings', '/admin?view=bookings'],
            'homepage' => ['Homepage', '/admin?view=homepage'],
            'offer-popup' => ['Offer Popup', '/admin?view=offer-popup'],
            'pages' => ['Pages & sections', '/admin?view=pages'],
            'posts' => ['Posts', '/admin?view=posts'],
            'templates' => ['Page templates', '/admin?view=templates'],
            'navigation' => ['Navigation', '/admin?view=navigation'],
            'media' => ['Media library', '/admin?view=media'],
            'appearance' => ['Appearance', '/admin?view=appearance'],
            'settings' => ['Store settings', '/admin?view=settings'],
            'footer' => ['Footer Management', '/admin?view=footer'],
        ];
        $links = array_slice($links, 0, 2, true)
            + ['product-options' => ['Product options', '/admin?view=product-options']]
            + ['reviews' => ['Product reviews', '/admin?view=reviews']]
            + array_slice($links, 2, null, true);
        $links = array_slice($links, 0, 4, true)
            + ['payments' => ['Product payments', '/admin?view=payments']]
            + array_slice($links, 4, null, true);
        $allowedViews = match ($admin['role']) {
            'master_admin' => array_keys($links),
            'content_admin' => ['overview', 'products', 'product-options', 'reviews', 'categories', 'bookings', 'payments', 'homepage', 'offer-popup', 'pages', 'posts', 'templates', 'navigation', 'media', 'appearance', 'footer'],
            'seo_admin' => ['overview', 'pages', 'posts', 'templates'],
            default => ['overview'],
        };
        $nav = '';
        foreach ($links as $key => [$label, $url]) {
            if (!in_array($key, $allowedViews, true)) continue;
            $nav .= '<a class="nav-link' . ($active === $key ? ' active' : '') . '" href="' . Response::url($url) . '">' . self::e($label) . '</a>';
        }
        $flash = $_SESSION['admin_flash'] ?? null;
        unset($_SESSION['admin_flash']);
        $notice = is_array($flash) ? '<div class="notice ' . self::e($flash['type']) . '">' . self::e($flash['message']) . '</div>' : '';
        $csrf = self::csrf();
        $html = '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . self::e($title) . ' · Store Admin</title><style>' . self::styles() . CmsAdminController::styles() . CmsAdminController::wpStyles() . '</style><body><div class="shell"><aside class="sidebar"><div class="brand"><div class="brand-mark">R</div><div><strong>Rudranjali</strong><small>STORE ADMIN</small></div></div><nav aria-label="Store admin">' . $nav . '</nav><div class="sidebar-bottom"><span class="avatar">' . self::e(mb_strtoupper(mb_substr((string)$admin['name'], 0, 1))) . '</span><div class="admin-name"><strong>' . self::e($admin['name']) . '</strong><small>' . self::e(str_replace('_', ' ', $admin['role'])) . '</small></div><form method="post" action="' . Response::url('/admin/logout') . '"><input type="hidden" name="_csrf" value="' . $csrf . '"><button class="logout" type="submit" aria-label="Sign out">↗</button></form></div></aside><main class="main"><header class="topbar"><div><p class="eyebrow">STORE CONTROL CENTER</p><h1>' . self::e($title) . '</h1></div><a class="store-link" href="' . self::e(CmsAdminController::storefrontUrl()) . '" target="_blank" rel="noopener">View storefront ↗</a></header>' . $notice . $content . '</main></div><script src="' . Response::url('/assets/admin-cms.js') . '" defer></script></body></html>';
        Response::html($html);
    }

    public static function requireAdmin(array $roles = []): array
    {
        $admin = $_SESSION['admin'] ?? null;
        if (!$admin || empty($admin['id']) || empty($admin['is_active'])) Response::redirect('/admin/login');
        if ($roles && !in_array($admin['role'], $roles, true)) Response::html('Forbidden', 403);
        return $admin;
    }

    public static function verifyCsrf(Request $request): void
    {
        $submitted = (string)($request->body['_csrf'] ?? '');
        if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $submitted)) Response::html('Session expired. Refresh and try again.', 419);
    }

    public static function fail(string $message): never
    {
        self::flash($message, 'error');
        $path = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $view = (string)($_GET['view'] ?? $_POST['view'] ?? match (true) {
            str_contains($path, '/admin/categories') => 'categories',
            str_contains($path, '/admin/products') => 'products',
            str_contains($path, '/admin/navigation') => 'navigation',
            str_contains($path, '/admin/homepage') => 'homepage',
            str_contains($path, '/admin/offer-popup') => 'offer-popup',
            str_contains($path, '/admin/bookings') => 'bookings',
            str_contains($path, '/admin/pages') => 'pages',
            str_contains($path, '/admin/posts') || str_contains($path, '/admin/post-categories') => 'posts',
            str_contains($path, '/admin/templates') => 'templates',
            str_contains($path, '/admin/appearance') => 'appearance',
            str_contains($path, '/admin/media') => 'media',
            str_contains($path, '/admin/settings') => 'settings',
            default => 'overview',
        });
        $target = '/admin?view=' . rawurlencode($view);
        $editId = filter_var($_POST['id'] ?? $_GET['edit'] ?? null, FILTER_VALIDATE_INT);
        if ($editId && in_array($view, ['products', 'pages', 'posts', 'templates'], true)) $target .= '&edit=' . $editId;
        Response::redirect($target);
    }

    public static function flash(string $message, string $type = 'success'): void
    {
        $_SESSION['admin_flash'] = ['message' => $message, 'type' => $type];
    }

    public static function csrf(): string
    {
        return self::e((string)($_SESSION['csrf_token'] ?? ''));
    }

    public static function input(string $label, string $name, mixed $value, bool $required = false, string $type = 'text', string $attributes = ''): string
    {
        return '<label class="field">' . self::e($label) . '<input type="' . self::e($type) . '" name="' . self::e($name) . '" value="' . self::e((string)$value) . '"' . ($required ? ' required' : '') . ' ' . $attributes . '></label>';
    }

    public static function textarea(string $label, string $name, string $value, int $rows = 8): string
    {
        return '<label class="field full">' . self::e($label) . '<textarea name="' . self::e($name) . '" rows="' . max(2, min(12, $rows)) . '">' . self::e($value) . '</textarea></label>';
    }

    public static function select(string $label, string $name, string $options): string
    {
        return '<label class="field">' . self::e($label) . '<select name="' . self::e($name) . '">' . $options . '</select></label>';
    }

    public static function options(array $values, string $selected): string
    {
        $html = '';
        foreach ($values as $value) $html .= '<option value="' . self::e($value) . '"' . ($selected === $value ? ' selected' : '') . '>' . self::e(ucfirst($value)) . '</option>';
        return $html;
    }

    public static function check(string $name, string $label, mixed $value): string
    {
        return '<label class="check"><input type="checkbox" name="' . self::e($name) . '" value="1"' . ((bool)$value ? ' checked' : '') . '> ' . self::e($label) . '</label>';
    }

    public static function deleteForm(string $path, int $id, string $message): string
    {
        return '<form class="inline-form compact" method="post" action="' . self::e(Response::url($path)) . '" data-confirm-delete data-confirm-message="' . self::e($message) . '"><input type="hidden" name="_csrf" value="' . self::csrf() . '"><input type="hidden" name="id" value="' . $id . '"><button class="button danger" type="submit">Delete</button></form>';
    }

    public static function slug(string $value, string $fallback): string
    {
        $source = trim($value) !== '' ? $value : $fallback;
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $source);
        return mb_substr(strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $ascii ?: $source), '-')), 0, 220);
    }

    public static function nullableText(mixed $value, int $maxLength): ?string
    {
        $text = trim((string)$value);
        if ($text === '') return null;
        if (mb_strlen($text) > $maxLength) self::fail('One of the text fields is too long.');
        return $text;
    }

    public static function audit(PDO $db, array $admin, string $action, string $resource, int|string|null $id): void
    {
        $statement = $db->prepare('INSERT INTO audit_logs (admin_id, action, resource_type, resource_id, ip_address) VALUES (?, ?, ?, ?, ?)');
        $statement->execute([$admin['id'], $action, $resource, $id === null ? null : (string)$id, $_SERVER['REMOTE_ADDR'] ?? null]);
    }

    private static function mediaFileIsReferenced(PDO $db, string $filename): bool
    {
        $columns = [
            ['products', 'image_url'],
            ['products', 'gallery'],
            ['product_images', 'image_url'],
            ['categories', 'image_url'],
            ['pages', 'featured_image'],
            ['pages', 'content_json'],
            ['page_sections', 'content_json'],
            ['posts', 'featured_image'],
            ['posts', 'content_json'],
            ['post_categories', 'image_url'],
            ['puja_items', 'image_url'],
            ['menu_items', 'url'],
        ];
        foreach ($columns as [$table, $column]) {
            $query = $db->prepare(sprintf('SELECT 1 FROM `%s` WHERE LOCATE(?, CAST(`%s` AS CHAR)) > 0 LIMIT 1', $table, $column));
            $query->execute([$filename]);
            if ($query->fetchColumn()) return true;
        }
        $settings = $db->prepare('SELECT 1 FROM website_settings WHERE LOCATE(?, CAST(setting_value AS CHAR)) > 0 LIMIT 1');
        $settings->execute([$filename]);
        if ($settings->fetchColumn()) return true;
        return false;
    }

    private static function categoryImageUrl(string $path): string
    {
        if (str_starts_with($path, '/images/')) return rtrim(CmsAdminController::storefrontUrl(), '/') . $path;
        return Response::url($path);
    }

    private static function homepageSettings(array $saved): array
    {
        $defaults = [
            'heroHeading' => 'Beautiful Dresses',
            'heroSubheading' => 'for Your',
            'heroNames' => 'Laddu Gopal, Radha Rani, Kanha Ji, Gopal Ji',
            'heroDescription' => 'Explore our diverse range of Sarees, Ghagras, Jewelry, Mukuts, and Singhasans for every deity. We offer both online and offline shopping experiences. Visit our physical store or contact us directly for assistance.',
            'heroStartingPrice' => '50',
            'heroSlide1' => '/images/banner1.jpg',
            'heroSlide2' => '/images/banner2.jpg',
            'heroSlide3' => '/images/banner3.jpg',
            'categoriesTitle' => 'Shop by Category',
            'categoriesSubtitle' => 'Find the perfect outfit for every occasion',
            'comboTitle' => 'Gopal Ji Special Combos',
            'comboSubtitle' => 'Full Shringar Set: Dress, Jewelry, Pagri & More',
            'bestsellersTitle' => 'Bestsellers',
            'bestsellersSubtitle' => 'Most loved by our devotees',
            'newArrivalsTitle' => 'New Arrivals',
            'newArrivalsSubtitle' => 'Fresh additions to our collection',
            'ourStoreTitle' => 'A Little Look at Our Store',
            'ourStoreDescription' => 'Explore a few sample views from our collection. Replace these demo visuals with photos or videos from your real shop so customers can see the store behind their orders.',
            'ourStoreSlides' => [
                [
                    'type' => 'image',
                    'src' => '/images/image%20(8).jpg',
                    'caption' => 'Demo product display · replace with your real shop photo',
                    'alt' => 'Sample pink devotional outfit and jewelry display',
                ],
                [
                    'type' => 'image',
                    'src' => '/images/image%20(9).jpg',
                    'caption' => 'Demo product display · replace with your real shop photo',
                    'alt' => 'Sample devotional outfit display',
                ],
                [
                    'type' => 'image',
                    'src' => '/images/image%20(10).jpg',
                    'caption' => 'Demo product display · replace with your real shop photo',
                    'alt' => 'Sample green devotional outfit display',
                ],
            ],
            'whatsappTitle' => 'Order via WhatsApp',
            'whatsappDescription' => 'আপনার পছন্দের ডিজাইনটি খুঁজে পাচ্ছেন না? সরাসরি হোয়াটসঅ্যাপে মেসেজ দিন, আমরা সাহায্য করব।',
            'whatsappButton' => 'Start Chatting',
            'seoTitle' => '',
            'metaDescription' => '',
            'showCategories' => true,
            'showCombos' => true,
            'showBestsellers' => true,
            'showNewArrivals' => true,
            'showOurStore' => true,
            'showWhatsApp' => true,
            'showReviews' => true,
            'showPujaFardo' => true,
        ];
        foreach ($defaults as $key => $default) {
            if (is_bool($default)) {
                if (is_bool($saved[$key] ?? null)) $defaults[$key] = $saved[$key];
            } elseif (is_array($default)) {
                if (is_array($saved[$key] ?? null)) $defaults[$key] = array_values($saved[$key]);
            } elseif (is_string($saved[$key] ?? null)) {
                $defaults[$key] = $saved[$key];
            }
        }
        return $defaults;
    }

    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function styles(): string
    {
        return ' :root{--wine:#772237;--orange:#ed701d;--ink:#281c20;--muted:#83777a;--line:#eee6e5;--paper:#fff;--wash:#faf7f6}*{box-sizing:border-box}body{margin:0;background:var(--wash);color:var(--ink);font:15px/1.5 system-ui,-apple-system,Segoe UI,sans-serif}.shell{min-height:100vh;display:flex}.sidebar{width:250px;position:fixed;inset:0 auto 0 0;background:#fff;border-right:1px solid var(--line);padding:28px 18px;display:flex;flex-direction:column}.brand{display:flex;align-items:center;gap:12px;padding:0 10px 34px}.brand strong{display:block;color:var(--wine);font-family:Georgia,serif;font-size:17px}.brand small,.admin-name small{display:block;color:var(--muted);font-size:10px;letter-spacing:.12em}.brand-mark{width:38px;height:38px;border-radius:12px;background:var(--wine);color:white;display:grid;place-items:center;font-family:Georgia,serif;font-size:22px}.sidebar nav{display:grid;gap:7px}.nav-link{padding:11px 12px;border-radius:9px;color:#5d4c51;text-decoration:none;font-weight:600;font-size:13px}.nav-link:hover,.nav-link.active{background:#f7ebed;color:var(--wine)}.sidebar-bottom{margin-top:auto;padding:16px 4px 0;border-top:1px solid var(--line);display:flex;align-items:center;gap:10px}.avatar{width:34px;height:34px;display:grid;place-items:center;background:#f5e9e9;color:var(--wine);font-weight:700;border-radius:50%}.admin-name{flex:1;min-width:0}.admin-name strong{font-size:12px}.admin-name small{text-transform:capitalize;letter-spacing:.03em}.logout{border:0;background:transparent;color:var(--muted);font-size:20px;cursor:pointer}.main{margin-left:250px;width:calc(100% - 250px);max-width:1450px;padding:36px 44px 60px}.topbar,.panel-heading{display:flex;align-items:center;justify-content:space-between;gap:18px}.topbar{margin-bottom:28px}.eyebrow{margin:0;color:var(--orange);font-weight:800;font-size:10px;letter-spacing:.15em}.topbar h1{font:700 32px/1.2 Georgia,serif;color:var(--wine);margin:7px 0}.store-link{color:var(--wine);font-weight:700;text-decoration:none;font-size:13px}.metric-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;margin-bottom:22px}.metric,.panel{background:var(--paper);border:1px solid var(--line);border-radius:13px}.metric{padding:20px}.metric span{display:block;color:var(--muted);font-size:12px}.metric strong{display:block;font:700 30px Georgia,serif;color:var(--wine);margin:10px 0 4px}.panel{padding:22px;margin-bottom:18px}.panel h2{margin:0 0 16px;font:700 20px Georgia,serif;color:var(--wine)}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:12px 0}.field{display:grid;gap:6px;color:#5d4c51;font-size:12px;font-weight:700;margin:8px 0}.field input,.field select,.field textarea{width:100%;min-width:0;padding:10px 11px;border:1px solid var(--line);border-radius:8px;background:#fff;color:var(--ink);font:inherit}.field textarea{resize:vertical;font-family:ui-monospace,monospace;font-size:12px}.field.full{margin:12px 0}.button{display:inline-block;border:0;border-radius:8px;background:var(--wine);color:#fff;padding:10px 15px;font-weight:700;text-decoration:none;cursor:pointer}.button:hover{background:#5f1c2d}.button.secondary{background:#eee6e5;color:var(--wine)}fieldset{border:1px solid var(--line);border-radius:8px;margin:12px 0;padding:10px}.check{display:inline-flex;align-items:center;gap:6px;margin:5px 14px 5px 0;font-size:13px}.check input{width:auto}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;text-align:left}th{font-size:10px;letter-spacing:.1em;color:var(--muted);font-weight:700}td,th{padding:12px 10px;border-bottom:1px solid var(--line);font-size:13px;vertical-align:top}td small{display:block;color:var(--muted);font-size:11px;margin-top:3px}.empty{text-align:center;color:var(--muted);padding:28px}.muted{color:var(--muted);font-size:12px}.inline-form{display:flex;align-items:end;gap:8px}.inline-form.compact .field{margin:0}.notice{padding:12px 16px;margin:0 0 18px;border-radius:9px;background:#e8f5eb;color:#17632d}.notice.error{background:#fdeaea;color:#922}.tags{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}.tag{border-radius:20px;padding:5px 10px;background:#f7ebed;color:var(--wine);font-size:12px}.media-grid{display:grid;gap:14px}.media-card{display:grid;grid-template-columns:140px 1fr;gap:18px;padding:14px;border:1px solid var(--line);border-radius:10px}.media-card img{width:140px;height:120px;object-fit:cover;border-radius:8px;background:#f3eeee}.login-page{min-height:100vh;display:grid;place-items:center;background:linear-gradient(145deg,#f8eeec,#fff)}@media(max-width:900px){.sidebar{width:205px}.main{margin-left:205px;width:calc(100% - 205px);padding:28px 22px}.metric-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:640px){.shell{display:block}.sidebar{position:static;width:100%;height:auto;padding:14px}.brand{padding:0 4px 12px}.sidebar nav{display:flex;overflow:auto}.nav-link{white-space:nowrap}.sidebar-bottom{display:none}.main{margin:0;padding:22px 14px;width:100%}.topbar h1{font-size:26px}.metric-grid{gap:9px}.metric{padding:14px}.form-grid{grid-template-columns:1fr}.panel{padding:15px}.media-card{grid-template-columns:1fr}.media-card img{width:100%;height:180px}}';
    }
}
