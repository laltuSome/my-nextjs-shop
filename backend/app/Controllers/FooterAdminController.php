<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

final class FooterAdminController
{
    private const SECTION_KINDS = ['links', 'support', 'social', 'payment', 'information', 'custom'];

    public static function view(): string
    {
        AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $settings = $db->query('SELECT * FROM footer_settings WHERE id = 1')->fetch() ?: [];
        $sections = $db->query("SELECT id, title, kind, placement, is_enabled, sort_order FROM footer_sections ORDER BY CASE placement WHEN 'main' THEN 0 ELSE 1 END, sort_order, id")->fetchAll();
        $itemsQuery = $db->prepare('SELECT id, label, url, image_url, is_enabled, sort_order FROM footer_items WHERE section_id = ? ORDER BY sort_order, id');

        $fields = [
            ['store_name', 'Store name', 160, true],
            ['brand_tagline', 'Brand tagline', 160, false],
            ['whatsapp', 'WhatsApp number (country code + number)', 80, false],
            ['whatsapp_label', 'WhatsApp button text', 100, false],
            ['phone', 'Contact phone number', 80, false],
            ['email', 'Contact email', 254, false],
            ['business_hours', 'Business hours', 500, false],
            ['business_hours_label', 'Business hours label', 100, false],
            ['maps_label', 'Map link label', 100, false],
            ['logo_url', 'Footer logo URL', 1000, false],
            ['maps_url', 'Google Maps location / embed URL', 1000, false],
        ];
        $formFields = '';
        foreach ($fields as [$name, $label, $maxLength, $required]) {
            $type = $name === 'email' ? 'email' : ($name === 'maps_url' ? 'url' : 'text');
            $formFields .= AdminPanelController::input($label, $name, $settings[$name] ?? '', $required, $type, 'maxlength="' . $maxLength . '"');
        }
        $formFields .= '<p class="muted" style="grid-column:1/-1">Use Google Maps Share → Embed a map URL to show the map preview in the footer. Other secure Google Maps links remain clickable.</p>';
        $formFields .= AdminPanelController::textarea('Complete store address', 'store_address', (string)($settings['store_address'] ?? ''), 3);
        $formFields .= AdminPanelController::textarea('Footer description', 'description', (string)($settings['description'] ?? ''), 4);
        $enabledFields = [
            'store_name_enabled' => 'Show store name',
            'brand_tagline_enabled' => 'Show brand tagline',
            'logo_enabled' => 'Show logo',
            'description_enabled' => 'Show description',
            'address_enabled' => 'Show address',
            'maps_enabled' => 'Show map link',
            'phone_enabled' => 'Show phone',
            'whatsapp_enabled' => 'Show WhatsApp button',
            'email_enabled' => 'Show email',
            'business_hours_enabled' => 'Show business hours',
            'copyright_enabled' => 'Show copyright',
        ];
        $toggles = '';
        foreach ($enabledFields as $name => $label) {
            $toggles .= AdminPanelController::check($name, $label, $settings[$name] ?? 1);
        }
        $settingsForm = '<section class="panel"><h2>Store and brand information</h2><p class="muted">These details are shown in the existing footer layout. Leave a field blank to omit its value.</p>'
            . '<form method="post" action="' . Response::url('/admin/footer/settings') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '">'
            . '<div class="form-grid">' . $formFields . '</div><fieldset><legend>Visible footer details</legend>' . $toggles . '</fieldset>'
            . AdminPanelController::input('Copyright text ({year} and {store} are optional)', 'copyright_text', $settings['copyright_text'] ?? '', false, 'text', 'maxlength="255"')
            . '<button class="button" type="submit">Save store information</button></form></section>';

        $newSection = '<section class="panel"><h2>Add footer section</h2><form method="post" action="' . Response::url('/admin/footer/sections') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><div class="form-grid">'
            . AdminPanelController::input('Section title', 'title', '', true, 'text', 'maxlength="160"')
            . AdminPanelController::select('Section type', 'kind', AdminPanelController::options(self::SECTION_KINDS, 'links'))
            . AdminPanelController::select('Display area', 'placement', AdminPanelController::options(['main', 'bottom'], 'main'))
            . AdminPanelController::input('Display order', 'sortOrder', '0', false, 'number', 'min="0" max="100000" step="1"')
            . '</div>' . AdminPanelController::check('isEnabled', 'Enabled', 1) . '<button class="button" type="submit">Add section</button></form></section>';

        $sectionPanels = '';
        foreach ($sections as $section) {
            $sectionId = (int)$section['id'];
            $itemsQuery->execute([$sectionId]);
            $items = $itemsQuery->fetchAll();
            $sectionForm = '<form method="post" action="' . Response::url('/admin/footer/sections') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><input type="hidden" name="id" value="' . $sectionId . '"><div class="form-grid">'
                . AdminPanelController::input('Section title', 'title', $section['title'], true, 'text', 'maxlength="160"')
                . AdminPanelController::select('Section type', 'kind', AdminPanelController::options(self::SECTION_KINDS, $section['kind']))
                . AdminPanelController::select('Display area', 'placement', AdminPanelController::options(['main', 'bottom'], $section['placement']))
                . AdminPanelController::input('Display order', 'sortOrder', (string)$section['sort_order'], false, 'number', 'min="0" max="100000" step="1"')
                . '</div>' . AdminPanelController::check('isEnabled', 'Enabled', $section['is_enabled'])
                . '<button class="button" type="submit">Save section</button></form>';
            $itemRows = '';
            foreach ($items as $item) {
                $itemId = (int)$item['id'];
                $itemRows .= '<div class="footer-item-editor"><form method="post" action="' . Response::url('/admin/footer/items') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><input type="hidden" name="id" value="' . $itemId . '"><input type="hidden" name="sectionId" value="' . $sectionId . '"><div class="form-grid">'
                    . AdminPanelController::input('Link or information label', 'label', $item['label'], true, 'text', 'maxlength="190"')
                    . AdminPanelController::input('Link URL (optional)', 'url', $item['url'] ?? '', false, 'text', 'maxlength="1000"')
                    . AdminPanelController::input('Payment icon image URL (optional)', 'imageUrl', $item['image_url'] ?? '', false, 'text', 'maxlength="1000"')
                    . AdminPanelController::input('Display order', 'sortOrder', (string)$item['sort_order'], false, 'number', 'min="0" max="100000" step="1"')
                    . '</div>' . AdminPanelController::check('isEnabled', 'Enabled', $item['is_enabled'])
                    . '<button class="button secondary" type="submit">Save item</button></form>'
                    . AdminPanelController::deleteForm('/admin/footer/items/delete', $itemId, 'Delete this footer item?') . '</div>';
            }
            $addItem = '<form method="post" action="' . Response::url('/admin/footer/items') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '"><input type="hidden" name="sectionId" value="' . $sectionId . '"><div class="form-grid">'
                . AdminPanelController::input('Link or information label', 'label', '', true, 'text', 'maxlength="190"')
                . AdminPanelController::input('Link URL (optional)', 'url', '', false, 'text', 'maxlength="1000"')
                . AdminPanelController::input('Payment icon image URL (optional)', 'imageUrl', '', false, 'text', 'maxlength="1000"')
                . AdminPanelController::input('Display order', 'sortOrder', '0', false, 'number', 'min="0" max="100000" step="1"')
                . '</div>' . AdminPanelController::check('isEnabled', 'Enabled', 1) . '<button class="button secondary" type="submit">Add item</button></form>';
            $sectionPanels .= '<section class="panel"><div class="panel-heading"><h2>' . AdminPanelController::e($section['title']) . '</h2><span class="tag">' . AdminPanelController::e($section['kind']) . ' · ' . count($items) . ' items</span></div>'
                . $sectionForm . '<h3>Section items</h3>' . ($itemRows ?: '<p class="empty">No items in this section yet.</p>')
                . '<h3>Add item</h3>' . $addItem
                . AdminPanelController::deleteForm('/admin/footer/sections/delete', $sectionId, 'Delete this footer section and all its items?')
                . '</section>';
        }

        return $settingsForm . $newSection . ($sectionPanels ?: '<section class="panel"><p class="empty">No footer sections yet. Add one above.</p></section>')
            . '<style>.footer-item-editor{padding:14px 0;border-top:1px solid #eee6e5}.footer-item-editor .inline-form{margin-top:8px}.panel h3{margin:18px 0 8px;font-size:14px;color:#772237}</style>';
    }

    public static function saveSettings(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $fields = [
            'store_name' => self::text($request->body['store_name'] ?? '', 160, 'Store name', true),
            'brand_tagline' => self::text($request->body['brand_tagline'] ?? '', 160, 'Brand tagline'),
            'store_address' => self::text($request->body['store_address'] ?? '', 5000, 'Store address'),
            'maps_url' => self::mapsUrl($request->body['maps_url'] ?? ''),
            'phone' => self::phone($request->body['phone'] ?? '', 'Contact phone'),
            'whatsapp' => self::phone($request->body['whatsapp'] ?? '', 'WhatsApp number'),
            'whatsapp_label' => self::text($request->body['whatsapp_label'] ?? '', 100, 'WhatsApp button text'),
            'email' => self::email($request->body['email'] ?? ''),
            'business_hours' => self::text($request->body['business_hours'] ?? '', 500, 'Business hours'),
            'business_hours_label' => self::text($request->body['business_hours_label'] ?? '', 100, 'Business hours label'),
            'maps_label' => self::text($request->body['maps_label'] ?? '', 100, 'Map link label'),
            'logo_url' => self::imageUrl($request->body['logo_url'] ?? '', 'Footer logo'),
            'description' => self::text($request->body['description'] ?? '', 5000, 'Footer description'),
            'copyright_text' => self::text($request->body['copyright_text'] ?? '', 255, 'Copyright text'),
        ];
        foreach ([
            'store_name_enabled', 'brand_tagline_enabled', 'address_enabled', 'maps_enabled',
            'phone_enabled', 'whatsapp_enabled', 'email_enabled', 'business_hours_enabled',
            'logo_enabled', 'description_enabled', 'copyright_enabled',
        ] as $flag) {
            $fields[$flag] = isset($request->body[$flag]) ? 1 : 0;
        }
        $db = Database::connection();
        $columns = array_keys($fields);
        $updates = implode(', ', array_map(static fn(string $column): string => "$column = VALUES($column)", $columns));
        $statement = $db->prepare('INSERT INTO footer_settings (id, ' . implode(', ', $columns) . ') VALUES (1, ' . implode(', ', array_fill(0, count($columns), '?')) . ') ON DUPLICATE KEY UPDATE ' . $updates);
        $statement->execute(array_values($fields));
        AdminPanelController::audit($db, $admin, 'footer.settings.updated', 'footer_settings', 1);
        self::saved('Footer store information saved.');
    }

    public static function saveSection(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $title = self::text($request->body['title'] ?? '', 160, 'Section title', true);
        $kind = (string)($request->body['kind'] ?? 'links');
        $placement = (string)($request->body['placement'] ?? 'main');
        $order = self::sortOrder($request->body['sortOrder'] ?? 0);
        if (!in_array($kind, self::SECTION_KINDS, true)) self::fail('Choose a valid footer section type.');
        if (!in_array($placement, ['main', 'bottom'], true)) self::fail('Choose a valid footer display area.');
        $enabled = isset($request->body['isEnabled']) ? 1 : 0;
        $id = self::optionalId($request->body['id'] ?? '');
        $db = Database::connection();
        if ($id === null) {
            $query = $db->prepare('INSERT INTO footer_sections (title, kind, placement, is_enabled, sort_order) VALUES (?, ?, ?, ?, ?)');
            $query->execute([$title, $kind, $placement, $enabled, $order]);
            $id = (int)$db->lastInsertId();
            $action = 'footer.section.created';
        } else {
            $query = $db->prepare('UPDATE footer_sections SET title = ?, kind = ?, placement = ?, is_enabled = ?, sort_order = ? WHERE id = ?');
            $query->execute([$title, $kind, $placement, $enabled, $order, $id]);
            if ($query->rowCount() === 0) {
                $exists = $db->prepare('SELECT 1 FROM footer_sections WHERE id = ?');
                $exists->execute([$id]);
                if (!$exists->fetchColumn()) self::fail('Footer section not found.');
            }
            $action = 'footer.section.updated';
        }
        AdminPanelController::audit($db, $admin, $action, 'footer_sections', $id);
        self::saved('Footer section saved.');
    }

    public static function deleteSection(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $id = self::requiredId($request->body['id'] ?? '');
        $db = Database::connection();
        $query = $db->prepare('DELETE FROM footer_sections WHERE id = ?');
        $query->execute([$id]);
        if ($query->rowCount() !== 1) self::fail('Footer section not found.');
        AdminPanelController::audit($db, $admin, 'footer.section.deleted', 'footer_sections', $id);
        self::saved('Footer section and its items deleted.');
    }

    public static function saveItem(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $sectionId = self::requiredId($request->body['sectionId'] ?? '');
        $id = self::optionalId($request->body['id'] ?? '');
        $label = self::text($request->body['label'] ?? '', 190, 'Footer item label', true);
        $url = self::linkUrl($request->body['url'] ?? '');
        $imageUrl = self::imageUrl($request->body['imageUrl'] ?? '', 'Payment icon');
        $order = self::sortOrder($request->body['sortOrder'] ?? 0);
        $enabled = isset($request->body['isEnabled']) ? 1 : 0;
        $db = Database::connection();
        $section = $db->prepare('SELECT id FROM footer_sections WHERE id = ?');
        $section->execute([$sectionId]);
        if (!$section->fetchColumn()) self::fail('Footer section not found.');

        if ($id === null) {
            $query = $db->prepare('INSERT INTO footer_items (section_id, label, url, image_url, is_enabled, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
            $query->execute([$sectionId, $label, $url, $imageUrl, $enabled, $order]);
            $id = (int)$db->lastInsertId();
            $action = 'footer.item.created';
        } else {
            $query = $db->prepare('UPDATE footer_items SET label = ?, url = ?, image_url = ?, is_enabled = ?, sort_order = ? WHERE id = ? AND section_id = ?');
            $query->execute([$label, $url, $imageUrl, $enabled, $order, $id, $sectionId]);
            if ($query->rowCount() === 0) {
                $exists = $db->prepare('SELECT 1 FROM footer_items WHERE id = ? AND section_id = ?');
                $exists->execute([$id, $sectionId]);
                if (!$exists->fetchColumn()) self::fail('Footer item not found in this section.');
            }
            $action = 'footer.item.updated';
        }
        AdminPanelController::audit($db, $admin, $action, 'footer_items', $id);
        self::saved('Footer item saved.');
    }

    public static function deleteItem(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $id = self::requiredId($request->body['id'] ?? '');
        $db = Database::connection();
        $query = $db->prepare('DELETE FROM footer_items WHERE id = ?');
        $query->execute([$id]);
        if ($query->rowCount() !== 1) self::fail('Footer item not found.');
        AdminPanelController::audit($db, $admin, 'footer.item.deleted', 'footer_items', $id);
        self::saved('Footer item deleted.');
    }

    private static function text(mixed $value, int $maxLength, string $label, bool $required = false): ?string
    {
        if (!is_string($value) && !is_numeric($value)) self::fail('Invalid ' . strtolower($label) . '.');
        $text = trim((string)$value);
        if (($required && $text === '') || mb_strlen($text) > $maxLength) self::fail('Check the ' . strtolower($label) . ' field.');
        return $text === '' ? null : $text;
    }

    private static function phone(mixed $value, string $label): ?string
    {
        $phone = self::text($value, 80, $label);
        if ($phone !== null && !preg_match('/^\+?[0-9][0-9 ()\-.]{2,78}$/', $phone)) self::fail('Enter a valid ' . strtolower($label) . '.');
        return $phone;
    }

    private static function email(mixed $value): ?string
    {
        $email = self::text($value, 254, 'Contact email');
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) self::fail('Enter a valid contact email.');
        return $email;
    }

    private static function mapsUrl(mixed $value): ?string
    {
        $url = self::text($value, 1000, 'Google Maps URL');
        if ($url === null) return null;
        $parts = parse_url($url);
        $host = strtolower((string)($parts['host'] ?? ''));
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $isGoogleMaps = $host === 'maps.app.goo.gl' || $host === 'google.com' || str_ends_with($host, '.google.com');
        if ($scheme !== 'https' || !$isGoogleMaps || isset($parts['user']) || isset($parts['pass'])) {
            self::fail('Use a secure Google Maps URL or embed URL.');
        }
        return $url;
    }

    private static function linkUrl(mixed $value): ?string
    {
        $url = self::text($value, 1000, 'Footer link URL');
        if ($url === null) return null;
        if (str_starts_with($url, '/') && !str_starts_with($url, '//') && !str_contains($url, '\\') && !preg_match('/[\x00-\x20]/', $url)) return $url;
        if (preg_match('/^mailto:/i', $url)) {
            $address = substr($url, 7);
            if (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) return $url;
        }
        if (preg_match('/^tel:\+?[0-9(). -]{3,30}$/i', $url)) return $url;
        $parts = parse_url($url);
        if (strtolower((string)($parts['scheme'] ?? '')) === 'https' && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])) return $url;
        self::fail('Use a site path, HTTPS URL, mail link, or phone link for a footer item.');
    }

    private static function imageUrl(mixed $value, string $label): ?string
    {
        $url = self::text($value, 1000, $label);
        if ($url === null) return null;
        if (str_starts_with($url, '/') && !str_starts_with($url, '//') && !str_contains($url, '\\') && !preg_match('/[\x00-\x20]/', $url)) return $url;
        $parts = parse_url($url);
        if (strtolower((string)($parts['scheme'] ?? '')) === 'https' && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])) return $url;
        self::fail($label . ' must be a site path or secure HTTPS URL.');
    }

    private static function sortOrder(mixed $value): int
    {
        $order = filter_var($value, FILTER_VALIDATE_INT);
        if ($order === false || $order < 0 || $order > 100000) self::fail('Display order must be a whole number between 0 and 100000.');
        return $order;
    }

    private static function optionalId(mixed $value): ?int
    {
        if ($value === '' || $value === null) return null;
        return self::requiredId($value);
    }

    private static function requiredId(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) self::fail('Invalid footer item or section.');
        return $id;
    }

    private static function fail(string $message): never
    {
        AdminPanelController::flash($message, 'error');
        Response::redirect('/admin?view=footer');
    }

    private static function saved(string $message): never
    {
        AdminPanelController::flash($message);
        Response::redirect('/admin?view=footer');
    }
}
