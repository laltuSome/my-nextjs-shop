<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

final class OfferPopupAdminController
{
    private const DEFAULTS = [
        'enabled' => false,
        'title' => '',
        'description' => '',
        'imageUrl' => '',
        'imageAlt' => '',
        'buttonLabel' => '',
        'buttonUrl' => '',
    ];

    public static function view(): string
    {
        AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        $db = Database::connection();
        $query = $db->prepare('SELECT setting_value FROM website_settings WHERE setting_key = ?');
        $query->execute(['offer_popup']);
        $saved = json_decode((string)($query->fetchColumn() ?: ''), true);
        $settings = array_merge(self::DEFAULTS, is_array($saved) ? $saved : []);
        foreach (['title', 'description', 'imageUrl', 'imageAlt', 'buttonLabel', 'buttonUrl'] as $key) {
            if (!is_string($settings[$key])) $settings[$key] = self::DEFAULTS[$key];
        }
        $settings['enabled'] = $settings['enabled'] === true;
        $media = $db->query("SELECT storage_path, original_name, title FROM media WHERE mime_type LIKE 'image/%' ORDER BY created_at DESC LIMIT 500")->fetchAll();

        return '<section class="panel"><h2>Offer popup settings</h2><p class="muted">The popup appears four seconds after a visit and stays dismissed for that browser session. Updating the offer content makes the new version eligible to appear again.</p>'
            . '<form method="post" action="' . Response::url('/admin/offer-popup') . '"><input type="hidden" name="_csrf" value="' . AdminPanelController::csrf() . '">'
            . '<div class="form-grid">'
            . AdminPanelController::input('Popup title (required when enabled)', 'title', $settings['title'], false, 'text', 'maxlength="160"')
            . AdminPanelController::textarea('Offer text', 'description', (string)$settings['description'], 5)
            . CmsAdminController::mediaPicker('Offer image (optional)', 'imageUrl', $settings['imageUrl'], $media)
            . AdminPanelController::input('Image alt text', 'imageAlt', $settings['imageAlt'], false, 'text', 'maxlength="255"')
            . AdminPanelController::input('Button text (optional)', 'buttonLabel', $settings['buttonLabel'], false, 'text', 'maxlength="100"')
            . AdminPanelController::input('Button URL (optional)', 'buttonUrl', $settings['buttonUrl'], false, 'text', 'maxlength="1000"')
            . '</div><fieldset><legend>Visibility</legend>' . AdminPanelController::check('enabled', 'Enable offer popup', $settings['enabled']) . '</fieldset>'
            . '<button class="button" type="submit">Save offer popup</button></form></section>';
    }

    public static function save(Request $request): never
    {
        $admin = AdminPanelController::requireAdmin(['master_admin', 'content_admin']);
        AdminPanelController::verifyCsrf($request);
        $enabled = ($request->body['enabled'] ?? null) === '1';
        $title = self::submittedText($request, 'title');
        $description = AdminPanelController::nullableText(self::submittedText($request, 'description'), 3000) ?? '';
        $imageUrl = CmsAdminController::safeUrlValue(self::submittedText($request, 'imageUrl'), 1000) ?? '';
        $imageAlt = AdminPanelController::nullableText(self::submittedText($request, 'imageAlt'), 255) ?? '';
        $buttonLabel = AdminPanelController::nullableText(self::submittedText($request, 'buttonLabel'), 100) ?? '';
        $buttonUrl = CmsAdminController::safeUrlValue(self::submittedText($request, 'buttonUrl'), 1000) ?? '';

        if (mb_strlen($title) > 160 || ($enabled && $title === '')) {
            AdminPanelController::fail('Enter a popup title of up to 160 characters before enabling the offer.');
        }
        if (($buttonLabel === '') !== ($buttonUrl === '')) {
            AdminPanelController::fail('Enter both the offer button text and URL, or leave both blank.');
        }

        $settings = [
            'enabled' => $enabled,
            'title' => $title,
            'description' => $description,
            'imageUrl' => $imageUrl,
            'imageAlt' => $imageAlt,
            'buttonLabel' => $buttonLabel,
            'buttonUrl' => $buttonUrl,
        ];
        $json = json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $db = Database::connection();
        $statement = $db->prepare(
            'INSERT INTO website_settings (setting_key, setting_value, is_public) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_public = 1'
        );
        $statement->execute(['offer_popup', $json]);
        AdminPanelController::audit($db, $admin, 'offer_popup.updated', 'website_settings', 'offer_popup');
        AdminPanelController::flash('Offer popup saved.');
        Response::redirect('/admin?view=offer-popup');
    }

    private static function submittedText(Request $request, string $key): string
    {
        $value = $request->body[$key] ?? '';
        if (!is_string($value) && !is_numeric($value)) AdminPanelController::fail('Invalid offer popup form data.');
        return trim((string)$value);
    }
}
