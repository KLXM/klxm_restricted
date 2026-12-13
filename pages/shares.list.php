<?php

declare(strict_types=1);

namespace KLXM\Restricted;

use KLXM\Restricted\Media\BoardShareService;
use rex;
use rex_addon;
use rex_article;
use rex_csrf_token;
use rex_string;
use rex_media_category;
use rex_request;
use rex_sql;
use rex_url;
use rex_view;

$user = rex::requireUser();
if (!$user->isAdmin() && !$user->hasPerm('klxm_restricted[share]')) {
    echo rex_view::error('Keine Berechtigung für Dateifreigaben.');
    return;
}

$addon = rex_addon::get('klxm_restricted');
rex_view::addJsFile($addon->getAssetsUrl('share-links.js'));
rex_view::addJsFile($addon->getAssetsUrl('file-share.js'));

$csrf = rex_csrf_token::factory('klxm_restricted_file_share');
$func = rex_request('func', 'string', '');
$shareMode = 'article';
$selectedCategoryId = rex_request('media_category_id', 'int', 0);
$sourceMode = rex_request('source_mode', 'string', 'category');
$selectedArticleId = rex_request('article_id', 'int', 0);

if ($selectedCategoryId <= 0) {
    $rootMediaCategories = rex_media_category::getRootCategories(false);
    if ($rootMediaCategories !== []) {
        $selectedCategoryId = (int) $rootMediaCategories[0]->getId();
    }
}

$defaultRequestValidDays = (int) rex_addon::get('klxm_restricted')->getConfig('share_request_valid_days', 3);
if ($defaultRequestValidDays <= 0) {
    $defaultRequestValidDays = 3;
}

$permissionManager = new PermissionManager();
$getMediaCategoryProtectionInfo = static function (rex_media_category $category) use ($permissionManager): array {
    $isProtected = Media\CategoryProtection::isProtected($category->getId());

    return [
        'icon_class' => $isProtected ? 'fa-lock' : 'fa-circle-o',
        'icon_style' => $isProtected ? '' : 'color:#9aa3ad;',
    ];
};

$buildMediaCategoryOptions = static function (array $categories, int $level = 0) use (&$buildMediaCategoryOptions, $getMediaCategoryProtectionInfo): string {
    $html = '';
    foreach ($categories as $category) {
        if (!$category instanceof rex_media_category) {
            continue;
        }

        $protectionInfo = $getMediaCategoryProtectionInfo($category);
        $prefix = str_repeat('&nbsp;&nbsp;', $level);
        $label = $category->getName();
        $iconStyleAttr = $protectionInfo['icon_style'] !== '' ? ' style="' . $protectionInfo['icon_style'] . '"' : '';
        $dataContent = '<span class="fa ' . $protectionInfo['icon_class'] . '"' . $iconStyleAttr . ' aria-hidden="true"></span> ' . $prefix . htmlspecialchars($label);
        $html .= '<option value="' . $category->getId() . '" data-content="' . htmlspecialchars($dataContent) . '">' . $prefix . htmlspecialchars($label) . '</option>';
        $html .= $buildMediaCategoryOptions($category->getChildren(false), $level + 1);
    }

    return $html;
};

$mediaCategoryOptionsHtml = $buildMediaCategoryOptions(rex_media_category::getRootCategories(false));

$buildMediaCategoryOptionsSelected = static function (array $categories, int $selectedId, int $level = 0) use (&$buildMediaCategoryOptionsSelected, $getMediaCategoryProtectionInfo): string {
    $html = '';
    foreach ($categories as $category) {
        if (!$category instanceof rex_media_category) {
            continue;
        }

        $protectionInfo = $getMediaCategoryProtectionInfo($category);
        $prefix = str_repeat('&nbsp;&nbsp;', $level);
        $isSelected = $category->getId() === $selectedId ? ' selected' : '';
        $label = $category->getName();
        $iconStyleAttr = $protectionInfo['icon_style'] !== '' ? ' style="' . $protectionInfo['icon_style'] . '"' : '';
        $dataContent = '<span class="fa ' . $protectionInfo['icon_class'] . '"' . $iconStyleAttr . ' aria-hidden="true"></span> ' . $prefix . htmlspecialchars($label);
        $html .= '<option value="' . $category->getId() . '" data-content="' . htmlspecialchars($dataContent) . '"' . $isSelected . '>' . $prefix . htmlspecialchars($label) . '</option>';
        $html .= $buildMediaCategoryOptionsSelected($category->getChildren(false), $selectedId, $level + 1);
    }

    return $html;
};

$decodeRequestFields = static function (string $rawJson): array {
    if ($rawJson === '') {
        return [];
    }

    $decoded = json_decode($rawJson, true);
    if (!is_array($decoded)) {
        return [];
    }

    $rows = [];
    foreach ($decoded as $row) {
        if (!is_array($row)) {
            continue;
        }

        $rows[] = [
            'key' => trim((string) ($row['key'] ?? '')),
            'label' => trim((string) ($row['label'] ?? '')),
            'type' => trim((string) ($row['type'] ?? 'text')),
            'required' => (int) ($row['required'] ?? 0) === 1 ? '1' : '0',
            'options' => trim((string) ($row['options'] ?? '')),
        ];
    }

    return $rows;
};

$decodeGroupedFiles = static function (string $rawJson): array {
    if ($rawJson === '') {
        return [];
    }

    $decoded = json_decode($rawJson, true);
    return is_array($decoded) ? $decoded : [];
};

$editShareId = 0;
$editShare = null;
if ($func === 'edit_share') {
    $editShareId = rex_request('share_id', 'int', 0);
    if ($editShareId > 0) {
        $editShare = BoardShareService::getShareById($editShareId);
        if ($editShare === null) {
            echo rex_view::error('Freigabe zum Bearbeiten nicht gefunden.');
            $editShareId = 0;
        } else {
            $shareMode = 'article';

            $sourceModeRequest = rex_request('source_mode', 'string', '');
            if ($sourceModeRequest === 'category' || $sourceModeRequest === 'manual' || $sourceModeRequest === 'categorized') {
                $sourceMode = $sourceModeRequest;
            } else {
                $sourceMode = (string) ($editShare['source_mode'] ?? 'category');
            }

            $selectedArticleId = (int) ($editShare['article_id'] ?? 0);

            $requestCategoryId = rex_request('media_category_id', 'int', 0);
            if ($requestCategoryId > 0) {
                $selectedCategoryId = $requestCategoryId;
            } else {
                $selectedCategoryId = (int) ($editShare['media_category_id'] ?? 0);
            }

            if ($selectedCategoryId <= 0) {
                $rootMediaCategories = rex_media_category::getRootCategories(false);
                if ($rootMediaCategories !== []) {
                    $selectedCategoryId = (int) $rootMediaCategories[0]->getId();
                }
            }
        }
    }
}

$defaultFormData = [
    'title' => '',
    'description' => '',
    'expires_at' => '',
    'max_downloads' => '0',
    'file_download_limit_rows' => [],
    'allow_zip' => true,
    'request_enabled' => true,
    'request_valid_days' => (string) $defaultRequestValidDays,
    'request_intro_text' => 'Bitte Formular ausfüllen. Danach senden wir den Freigabelink per E-Mail.',
    'manual_files' => [],
    'manual_groups' => [],
    'categorized_groups' => [],
    'request_fields' => [],
    'legal_imprint' => '',
    'legal_privacy' => '',
    'legal_terms' => '',
    'legal_terms_required' => false,
    'survey_enabled' => 0,
    // neue Freigaben starten offline: erst einrichten und prüfen, dann online schalten
    'online' => false,
    'survey_intro' => '',
    'survey_questions' => '',
    'file_sort' => BoardShareService::FILE_SORT_TITLE,
    'file_order' => [],
];

// Aus mediaplace (Mehrfachauswahl oder Detailansicht): files=a.pdf,b.jpg → neue Freigabe mit diesen Dateien.
// Kategorisierter Share, weil die Dateien aus verschiedenen Kategorien stammen können.
$prefillFiles = [];
if ($func === 'new_share') {
    foreach (explode(',', rex_request('files', 'string', '')) as $prefillFile) {
        $prefillFile = trim($prefillFile);
        if ($prefillFile !== '' && basename($prefillFile) === $prefillFile && \rex_media::get($prefillFile)) {
            $prefillFiles[] = $prefillFile;
        }
    }
    $prefillFiles = Media\SharePermission::split(array_values(array_unique($prefillFiles)))['allowed'];
    if ($prefillFiles !== []) {
        $sourceMode = 'categorized';
        $defaultFormData['categorized_groups'] = [[
            'name' => '',
            'source' => 'manual',
            'media_category_id' => 0,
            'files' => $prefillFiles,
        ]];
    }
}

if (is_array($editShare)) {
    $defaultFormData['title'] = (string) ($editShare['title'] ?? '');
    $defaultFormData['online'] = (int) ($editShare['status'] ?? 0) === 1;
    $defaultFormData['description'] = (string) ($editShare['description'] ?? '');
    $defaultFormData['expires_at'] = (string) ($editShare['expires_at'] ?? '');
    $defaultFormData['max_downloads'] = (string) ((int) ($editShare['max_downloads'] ?? 0));
    $defaultFormData['file_download_limit_rows'] = [];
    $rawFileLimits = trim((string) ($editShare['file_download_limits_json'] ?? ''));
    if ($rawFileLimits !== '') {
        $decodedFileLimits = json_decode($rawFileLimits, true);
        if (is_array($decodedFileLimits)) {
            foreach ($decodedFileLimits as $filename => $maxDownloadsPerFile) {
                if (!is_string($filename) || $filename === '') {
                    continue;
                }
                $maxPerFile = (int) $maxDownloadsPerFile;
                if ($maxPerFile <= 0) {
                    continue;
                }
                $defaultFormData['file_download_limit_rows'][] = [
                    'medialist' => $filename,
                    'max' => (string) $maxPerFile,
                ];
            }
        }
    }
    $defaultFormData['allow_zip'] = (int) ($editShare['allow_zip'] ?? 0) === 1;
    $defaultFormData['request_enabled'] = (int) ($editShare['request_enabled'] ?? 0) === 1;
    $defaultFormData['request_valid_days'] = (string) max(1, (int) ($editShare['request_valid_days'] ?? $defaultRequestValidDays));
    $defaultFormData['request_intro_text'] = trim((string) ($editShare['request_intro_text'] ?? '')) !== ''
        ? (string) $editShare['request_intro_text']
        : $defaultFormData['request_intro_text'];
    $defaultFormData['request_fields'] = $decodeRequestFields((string) ($editShare['request_form_json'] ?? ''));
    $defaultFormData['legal_imprint'] = (string) ($editShare['legal_imprint'] ?? '');
    $defaultFormData['legal_privacy'] = (string) ($editShare['legal_privacy'] ?? '');
    $defaultFormData['legal_terms'] = (string) ($editShare['legal_terms'] ?? '');
    $defaultFormData['legal_terms_required'] = (int) ($editShare['legal_terms_required'] ?? 0) === 1;
    $defaultFormData['survey_enabled'] = (int) ($editShare['survey_enabled'] ?? 0);
    $defaultFormData['survey_intro'] = (string) ($editShare['survey_intro'] ?? '');
    $defaultFormData['survey_questions'] = (string) ($editShare['survey_questions'] ?? '');
    $defaultFormData['file_sort'] = BoardShareService::fileSort($editShare);
    $defaultFormData['file_order'] = BoardShareService::fileOrder($editShare);

    $groupedFiles = $decodeGroupedFiles((string) ($editShare['grouped_files'] ?? ''));
    if ($sourceMode === 'manual') {
        $manualFiles = [];
        $manualGroups = [];
        foreach ($groupedFiles as $group) {
            if (!is_array($group)) {
                continue;
            }
            $groupName = trim((string) ($group['name'] ?? 'Allgemein'));
            $files = $group['files'] ?? [];
            if (!is_array($files)) {
                continue;
            }
            foreach ($files as $file) {
                if (!is_string($file) || $file === '') {
                    continue;
                }
                $manualFiles[] = $file;
                $manualGroups[$file] = $groupName;
            }
        }
        $defaultFormData['manual_files'] = array_values(array_unique($manualFiles));
        $defaultFormData['manual_groups'] = $manualGroups;
    }

    if ($sourceMode === 'categorized' && is_array($groupedFiles)) {
        $defaultFormData['categorized_groups'] = $groupedFiles;
    }
}

if ($func === 'toggle_status') {
    if (!$csrf->isValid()) {
        echo rex_view::error('Aktion abgelehnt (ungueltiger CSRF-Token).');
    } else {
        $toggleShare = BoardShareService::getShareById(rex_request('share_id', 'int', 0));
        if ($toggleShare !== null) {
            $online = (int) ($toggleShare['status'] ?? 0) !== 1;
            BoardShareService::setStatus((int) $toggleShare['id'], $online);
            $toggleTitle = trim((string) ($toggleShare['title'] ?? '')) !== '' ? (string) $toggleShare['title'] : 'Freigabe #' . (int) $toggleShare['id'];
            echo $online
                ? rex_view::success('„' . rex_escape($toggleTitle) . '“ ist jetzt online – auf der Website sichtbar.')
                : rex_view::success('„' . rex_escape($toggleTitle) . '“ ist jetzt offline – Besucher sehen nichts mehr, Links funktionieren nicht.');
        }
    }
}

if ($func === 'delete_share') {
    if (!$csrf->isValid()) {
        echo rex_view::error('Aktion abgelehnt (ungueltiger CSRF-Token).');
    } else {
        $shareId = rex_request('share_id', 'int', 0);
        if ($shareId > 0) {
            BoardShareService::deleteShare($shareId);
            echo rex_view::success('Freigabe wurde entfernt.');
        }
    }
}

$createdShareUrl = '';
$createdShareOnline = true;
if (rex_request('create_file_share', 'int', 0) === 1) {
    if (!$csrf->isValid()) {
        echo rex_view::error('Aktion abgelehnt (ungueltiger CSRF-Token).');
    } else {
        $articleId = rex_request('article_id', 'int', 0);
        $editShareIdPost = rex_request('edit_share_id', 'int', 0);
        $shareMode = 'article';
        $sourceMode = rex_request('source_mode', 'string', 'category');
        $mediaCategoryId = rex_request('media_category_id', 'int', 0);
        $manualFiles = rex_request('manual_files', 'array', []);
        $manualGroups = rex_request('manual_groups', 'array', []);
        $title = trim(rex_request('share_title', 'string', ''));
        $shareOnline = rex_request('share_online', 'int', 0) === 1;
        $description = trim(rex_request('share_description', 'string', ''));
        $password = rex_request('share_password', 'string', '');
        $clearPassword = rex_request('clear_password', 'int', 0) === 1;
        $expiresRaw = trim(rex_request('expires_at', 'string', ''));
        $allowZip = rex_request('allow_zip', 'int', 0) === 1;
        $maxDownloads = rex_request('max_downloads', 'int', 0);
        $fileLimitMedialists = rex_request('file_limit_medialist', 'array', []);
        $fileLimitValues = rex_request('file_limit_value', 'array', []);
        $requestIntroText = trim(rex_request('request_intro_text', 'string', ''));
        $requestEnabled = rex_request('request_enabled', 'int', 0) === 1;
        $requestValidDays = rex_request('request_valid_days', 'int', $defaultRequestValidDays);
        $requestFieldKeys = rex_request('request_field_key', 'array', []);
        $requestFieldLabels = rex_request('request_field_label', 'array', []);
        $requestFieldTypes = rex_request('request_field_type', 'array', []);
        $requestFieldRequired = rex_request('request_field_required', 'array', []);
        $requestFieldOptions = rex_request('request_field_options', 'array', []);
        $categorizedGroupNames = rex_request('categorized_group_name', 'array', []);
        $categorizedGroupSources = rex_request('categorized_group_source', 'array', []);
        $categorizedGroupCategoryIds = rex_request('categorized_group_media_category_id', 'array', []);
        $categorizedGroupManualFiles = rex_request('categorized_group_manual_files', 'array', []);
        $categorizedGroupManualMedialists = rex_request('categorized_group_manual_medialist', 'array', []);
        // Rechtliches: Adresse hat Vorrang vor der gewählten Seite
        $surveyEnabled = rex_request('survey_enabled', 'int', 0);
        $surveyIntro = rex_request('survey_intro', 'string', '');
        $surveyQuestions = rex_request('survey_questions', 'string', '');
        $fileSort = rex_request('file_sort', 'string', BoardShareService::FILE_SORT_TITLE);
        $fileOrder = json_decode(rex_request('file_order', 'string', '[]'), true);
        $fileOrder = is_array($fileOrder) ? $fileOrder : [];
        // Fragen-Baukasten: je Frage Text, Art und Antworten (eine je Zeile) – gespeichert wie bisher als „Frage | A | B“
        $surveyBuilder = rex_request('survey_q', 'array', []);
        if (rex_request('survey_builder', 'int', 0) === 1) {
            $surveyLines = [];
            foreach ($surveyBuilder as $surveyRow) {
                if (!is_array($surveyRow)) {
                    continue;
                }
                $clean = static fn (string $v): string => trim(str_replace(['|', "\r", "\n"], ['/', ' ', ' '], $v));
                $questionLabel = $clean((string) ($surveyRow['label'] ?? ''));
                if ($questionLabel === '') {
                    continue;
                }
                $answers = [];
                if (($surveyRow['type'] ?? 'choice') === 'choice') {
                    foreach (preg_split('~\R~', (string) ($surveyRow['options'] ?? '')) ?: [] as $answer) {
                        $answer = $clean($answer);
                        if ($answer !== '') {
                            $answers[] = $answer;
                        }
                    }
                }
                $surveyLines[] = implode(' | ', array_merge([$questionLabel], $answers));
            }
            $surveyQuestions = implode("\n", $surveyLines);
        }
        $legal = ['terms_required' => rex_request('legal_terms_required', 'int', 0) === 1];
        foreach (['imprint', 'privacy', 'terms'] as $legalKey) {
            $legalUrl = trim(rex_request('legal_' . $legalKey . '_url', 'string', ''));
            $legalArticle = rex_request('legal_' . $legalKey . '_article', 'int', 0);
            $legal[$legalKey] = $legalUrl !== '' ? $legalUrl : ($legalArticle > 0 ? (string) $legalArticle : '');
        }

        $fileDownloadLimits = [];
        foreach (array_unique(array_merge(array_keys($fileLimitMedialists), array_keys($fileLimitValues))) as $i) {
            $medialistRaw = isset($fileLimitMedialists[$i]) && is_string($fileLimitMedialists[$i]) ? trim($fileLimitMedialists[$i]) : '';
            $maxRaw = isset($fileLimitValues[$i]) && is_string($fileLimitValues[$i]) ? trim($fileLimitValues[$i]) : '';

            if ($medialistRaw === '' || $maxRaw === '' || !ctype_digit($maxRaw)) {
                continue;
            }

            $maxValue = (int) $maxRaw;
            if ($maxValue <= 0) {
                continue;
            }

            $selectedFiles = array_filter(array_map('trim', explode(',', $medialistRaw)), static fn (string $value): bool => $value !== '');
            foreach ($selectedFiles as $selectedFile) {
                if (basename($selectedFile) !== $selectedFile || str_contains($selectedFile, '/') || str_contains($selectedFile, '\\')) {
                    continue;
                }
                $fileDownloadLimits[$selectedFile] = $maxValue;
            }
        }

        $requestFields = [];
        $rowCount = max(count($requestFieldKeys), count($requestFieldLabels), count($requestFieldTypes));
        $allowedTypes = ['text', 'textarea', 'checkbox', 'select', 'radio', 'rating'];
        for ($i = 0; $i < $rowCount; $i++) {
            $key = isset($requestFieldKeys[$i]) && is_string($requestFieldKeys[$i]) ? trim($requestFieldKeys[$i]) : '';
            $labelForKey = isset($requestFieldLabels[$i]) && is_string($requestFieldLabels[$i]) ? trim($requestFieldLabels[$i]) : '';
            if ($key === '' && $labelForKey !== '') {
                $key = substr(rex_string::normalize($labelForKey), 0, 40) ?: 'feld';
            }
            $baseKey = $key;
            $keyNo = 2;
            while ($key !== '' && in_array($key, array_column($requestFields, 'key'), true)) {
                $key = $baseKey . '_' . $keyNo++;
            }
            $label = isset($requestFieldLabels[$i]) && is_string($requestFieldLabels[$i]) ? trim($requestFieldLabels[$i]) : '';
            $type = isset($requestFieldTypes[$i]) && is_string($requestFieldTypes[$i]) ? trim($requestFieldTypes[$i]) : 'text';
            $requiredRaw = $requestFieldRequired[$i] ?? '0';
            $options = isset($requestFieldOptions[$i]) && is_string($requestFieldOptions[$i]) ? trim($requestFieldOptions[$i]) : '';

            if ($key === '' || $label === '' || !in_array($type, $allowedTypes, true)) {
                continue;
            }

            $requestFields[] = [
                'key' => $key,
                'label' => $label,
                'type' => $type,
                'required' => ((string) $requiredRaw === '1' || (string) $requiredRaw === 'on') ? 1 : 0,
                'options' => $options,
            ];
        }

        if ($articleId <= 0 || !rex_article::get($articleId)) {
            echo rex_view::error('Bitte eine gültige REDAXO-Seite für die Ausgabe wählen.');
        } elseif ($sourceMode !== 'category' && $sourceMode !== 'manual' && $sourceMode !== 'categorized') {
            echo rex_view::error('Ungueltiger Quellenmodus.');
        } elseif ($mediaCategoryId <= 0 && $sourceMode !== 'categorized') {
            echo rex_view::error('Bitte eine Medienkategorie wählen.');
        } else {
            $availableRows = $mediaCategoryId > 0 ? BoardShareService::getMediaForCategory($mediaCategoryId) : [];
            $allowedFiles = [];
            foreach ($availableRows as $row) {
                $allowedFiles[] = $row['filename'];
            }
            // Rubriken frei zusammenstellen: Dateien aus beliebigen Kategorien (vorher nur aus der oben gewählten –
            // alle anderen gingen beim Speichern verloren)
            $isAllowedCategorizedFile = static fn (string $filename): bool => basename($filename) === $filename && \rex_media::get($filename) !== null;

            $validManualFiles = [];
            foreach ($manualFiles as $filename) {
                if (!is_string($filename) || $filename === '') {
                    continue;
                }

                if (in_array($filename, $allowedFiles, true)) {
                    $validManualFiles[] = $filename;
                }
            }
            $validManualFiles = array_values(array_unique($validManualFiles));

            $categorizedGroups = [];
            if ($sourceMode === 'categorized') {
                $groupKeys = array_values(array_unique(array_merge(
                    array_keys($categorizedGroupNames),
                    array_keys($categorizedGroupSources),
                    array_keys($categorizedGroupCategoryIds),
                    array_keys($categorizedGroupManualFiles),
                    array_keys($categorizedGroupManualMedialists)
                )));
                sort($groupKeys);

                foreach ($groupKeys as $groupKey) {
                    $groupName = isset($categorizedGroupNames[$groupKey]) && is_string($categorizedGroupNames[$groupKey]) ? trim($categorizedGroupNames[$groupKey]) : '';
                    $groupSource = isset($categorizedGroupSources[$groupKey]) && is_string($categorizedGroupSources[$groupKey]) ? trim($categorizedGroupSources[$groupKey]) : 'manual';
                    $groupCategoryId = isset($categorizedGroupCategoryIds[$groupKey]) ? (int) $categorizedGroupCategoryIds[$groupKey] : 0;

                    if ($groupName === '') {
                        // ohne Namen (z. B. Freigabe aus mediaplace): eine Rubrik „Dateien“ statt verwerfen
                        $groupName = 'Dateien';
                    }

                    if ($groupSource === 'media_category') {
                        if ($groupCategoryId <= 0) {
                            continue;
                        }

                        $categorizedGroups[] = [
                            'name' => $groupName,
                            'source' => 'media_category',
                            'media_category_id' => $groupCategoryId,
                            'files' => [],
                        ];
                        continue;
                    }

                    $manualList = [];
                    $rawManual = $categorizedGroupManualFiles[$groupKey] ?? [];
                    if (is_array($rawManual)) {
                        foreach ($rawManual as $item) {
                            if (!is_string($item) || $item === '') {
                                continue;
                            }
                            if ($isAllowedCategorizedFile($item)) {
                                $manualList[] = $item;
                            }
                        }
                    }

                    if ($manualList === []) {
                        $rawMedialist = $categorizedGroupManualMedialists[$groupKey] ?? '';
                        if (is_string($rawMedialist) && trim($rawMedialist) !== '') {
                            $rawItems = explode(',', $rawMedialist);
                            foreach ($rawItems as $item) {
                                $filename = trim((string) $item);
                                if ($filename === '') {
                                    continue;
                                }
                                if ($isAllowedCategorizedFile($filename)) {
                                    $manualList[] = $filename;
                                }
                            }
                        }
                    }

                    $manualList = array_values(array_unique($manualList));
                    if ($manualList === []) {
                        continue;
                    }

                    $categorizedGroups[] = [
                        'name' => $groupName,
                        'source' => 'manual',
                        'media_category_id' => 0,
                        'files' => $manualList,
                    ];
                }
            }

            // Teilen nur, was der Benutzer im Medienpool selbst sehen darf (Kategorien und Dateien)
            $deniedShare = [];
            if ($sourceMode === 'category' && !Media\SharePermission::canShareCategory($mediaCategoryId)) {
                $deniedShare[] = 'Medienkategorie #' . $mediaCategoryId;
            }
            if ($sourceMode === 'manual' && !Media\SharePermission::canAccessCategory($mediaCategoryId)) {
                $deniedShare[] = 'Medienkategorie #' . $mediaCategoryId;
            }
            foreach ($sourceMode === 'manual' ? $validManualFiles : [] as $deniedCheckFile) {
                if (!Media\SharePermission::canShareFile($deniedCheckFile)) {
                    $deniedShare[] = $deniedCheckFile;
                }
            }
            foreach ($sourceMode === 'categorized' ? $categorizedGroups : [] as $deniedCheckGroup) {
                if (($deniedCheckGroup['source'] ?? '') === 'media_category' && !Media\SharePermission::canShareCategory((int) $deniedCheckGroup['media_category_id'])) {
                    $deniedShare[] = 'Medienkategorie #' . (int) $deniedCheckGroup['media_category_id'];
                }
                foreach ((array) ($deniedCheckGroup['files'] ?? []) as $deniedCheckFile) {
                    if (!Media\SharePermission::canShareFile((string) $deniedCheckFile)) {
                        $deniedShare[] = (string) $deniedCheckFile;
                    }
                }
            }

            if ($deniedShare !== []) {
                echo rex_view::error('Nicht gespeichert – nicht teilbar: ' . htmlspecialchars(implode(', ', array_unique($deniedShare))) . '. Geteilt werden kann nur aus <strong>geschützten Ordnern</strong>, auf die ihr im Medienpool Zugriff habt. Ungeschützte Ordner in MediaPlace über ⋮ → Ordner schützen schützen.');
            } elseif ($sourceMode === 'manual' && $validManualFiles === []) {
                echo rex_view::error('Bitte mindestens eine Datei ankreuzen.');
            } elseif ($sourceMode === 'categorized' && $categorizedGroups === []) {
                echo rex_view::error('Bitte mindestens eine Rubrik mit Dateien oder einer Medienkategorie anlegen.');
            } else {
                $expiresAt = null;
                if ($expiresRaw !== '') {
                    $expiresTimestamp = strtotime($expiresRaw);
                    if ($expiresTimestamp !== false) {
                        $expiresAt = date('Y-m-d H:i:s', $expiresTimestamp);
                    }
                }

                if ($editShareIdPost > 0) {
                    BoardShareService::updateShare(
                        $editShareIdPost,
                        $shareMode,
                        $shareMode === 'article' ? $articleId : 0,
                        $sourceMode,
                        $mediaCategoryId,
                        $validManualFiles,
                        is_array($manualGroups) ? $manualGroups : [],
                        $categorizedGroups,
                        $requestEnabled,
                        max(1, $requestValidDays),
                        $requestFields,
                        $requestIntroText !== '' ? $requestIntroText : null,
                        $title !== '' ? $title : null,
                        $description !== '' ? $description : null,
                        $allowZip,
                        $password !== '' ? $password : null,
                        $clearPassword,
                        $expiresAt,
                        $maxDownloads > 0 ? $maxDownloads : null,
                        $fileDownloadLimits
                    );

                    $updatedShare = BoardShareService::getShareById($editShareIdPost);
                    $tokenPlain = trim((string) ($updatedShare['token_plain'] ?? ''));
                    if ($tokenPlain !== '') {
                        $relativeUrl = BoardShareService::buildPublicShareUrl($shareMode, $shareMode === 'article' ? $articleId : 0, $tokenPlain);
                        $createdShareUrl = rtrim((string) rex::getServer(), '/') . $relativeUrl;
                    }
                    echo rex_view::success('Dateifreigabe wurde aktualisiert.');
                    $editShareId = 0;
                    $editShare = null;
                    $defaultFormData['title'] = '';
                    $defaultFormData['description'] = '';
                    $defaultFormData['expires_at'] = '';
                    $defaultFormData['max_downloads'] = '0';
                    $defaultFormData['file_download_limit_rows'] = [];
                    BoardShareService::saveLegal($editShareIdPost, $legal);
                    BoardShareService::saveSurvey($editShareIdPost, $surveyEnabled, $surveyIntro, $surveyQuestions);
                    BoardShareService::saveFileOrder($editShareIdPost, $fileSort, $fileOrder);
                    BoardShareService::setStatus($editShareIdPost, $shareOnline);
                    $defaultFormData['allow_zip'] = true;
                    $defaultFormData['request_enabled'] = true;
                    $defaultFormData['request_valid_days'] = (string) $defaultRequestValidDays;
                    $defaultFormData['request_intro_text'] = 'Bitte Formular ausfüllen. Danach senden wir den Freigabelink per E-Mail.';
                    $defaultFormData['request_fields'] = [];
                    $defaultFormData['categorized_groups'] = [];
                    $defaultFormData['manual_files'] = [];
                    $defaultFormData['manual_groups'] = [];
                } else {
                    $token = BoardShareService::createShare(
                        $shareMode,
                        $shareMode === 'article' ? $articleId : 0,
                        $sourceMode,
                        $mediaCategoryId,
                        $validManualFiles,
                        is_array($manualGroups) ? $manualGroups : [],
                        $categorizedGroups,
                        $requestEnabled,
                        max(1, $requestValidDays),
                        $requestFields,
                        $requestIntroText !== '' ? $requestIntroText : null,
                        $title !== '' ? $title : null,
                        $description !== '' ? $description : null,
                        $allowZip,
                        $password !== '' ? $password : null,
                        $expiresAt,
                        $maxDownloads > 0 ? $maxDownloads : null,
                        $fileDownloadLimits,
                        $user->getLogin()
                    );

                    $newShareId = BoardShareService::idForToken($token);
                    BoardShareService::saveLegal($newShareId, $legal);
                    BoardShareService::saveSurvey($newShareId, $surveyEnabled, $surveyIntro, $surveyQuestions);
                    BoardShareService::saveFileOrder($newShareId, $fileSort, $fileOrder);
                    BoardShareService::setStatus($newShareId, $shareOnline);
                    $createdShareOnline = $shareOnline;
                    $relativeUrl = BoardShareService::buildPublicShareUrl($shareMode, $shareMode === 'article' ? $articleId : 0, $token);
                    $createdShareUrl = rtrim((string) rex::getServer(), '/') . $relativeUrl;
                }
            }
        }
    }
}

$categorySelectHtml = '<select id="media_category_id" name="media_category_id" class="form-control selectpicker" data-live-search="true" onchange="this.form.submit();">';
$categorySelectHtml .= $buildMediaCategoryOptionsSelected(rex_media_category::getRootCategories(false), $selectedCategoryId);
$categorySelectHtml .= '</select>';

$mediaRows = $selectedCategoryId > 0 ? BoardShareService::getMediaForCategory($selectedCategoryId) : [];
$shares = BoardShareService::getShares();

$downloadEventsByShare = [];
$topFileByShare = [];
$topCategoryByShare = [];

$downloadCountRows = rex_sql::factory()->getArray(
    'SELECT share_id, COUNT(*) AS cnt FROM ' . rex::getTable('klxm_restricted_file_share_download') . ' GROUP BY share_id'
);
foreach ($downloadCountRows as $row) {
    $downloadEventsByShare[(int) $row['share_id']] = (int) ($row['cnt'] ?? 0);
}

$topFileRows = rex_sql::factory()->getArray(
    'SELECT share_id, filename, COUNT(*) AS cnt '
    . 'FROM ' . rex::getTable('klxm_restricted_file_share_download') . ' '
    . 'GROUP BY share_id, filename '
    . 'ORDER BY share_id ASC, cnt DESC, filename ASC'
);
foreach ($topFileRows as $row) {
    $shareId = (int) ($row['share_id'] ?? 0);
    if ($shareId <= 0 || isset($topFileByShare[$shareId])) {
        continue;
    }

    $topFileByShare[$shareId] = [
        'filename' => (string) ($row['filename'] ?? ''),
        'downloads' => (int) ($row['cnt'] ?? 0),
    ];
}

$topCategoryRows = rex_sql::factory()->getArray(
    'SELECT dl.share_id, m.category_id, COUNT(*) AS cnt '
    . 'FROM ' . rex::getTable('klxm_restricted_file_share_download') . ' dl '
    . 'LEFT JOIN ' . rex::getTable('media') . ' m ON m.filename = dl.filename '
    . 'GROUP BY dl.share_id, m.category_id '
    . 'ORDER BY dl.share_id ASC, cnt DESC, m.category_id ASC'
);
foreach ($topCategoryRows as $row) {
    $shareId = (int) ($row['share_id'] ?? 0);
    if ($shareId <= 0 || isset($topCategoryByShare[$shareId])) {
        continue;
    }

    $topCategoryByShare[$shareId] = [
        'category_id' => (int) ($row['category_id'] ?? 0),
        'downloads' => (int) ($row['cnt'] ?? 0),
    ];
}

$showForm = (in_array($func, ['edit_share', 'new_share'], true) || rex_request('create_file_share', 'int', 0) === 1) && $createdShareUrl === '';
$newShareUrl = rex_url::backendController([
    'page' => 'klxm_restricted/shares/list',
    'func' => 'new_share',
    'media_category_id' => $selectedCategoryId,
    'source_mode' => $sourceMode,
]);
$listUrl = rex_url::backendController([
    'page' => 'klxm_restricted/shares/list',
]);

if ($showForm) {
$openSection = static function (int $number, string $title, string $help = '', string $icon = ''): void {
    echo '<section class="panel panel-default klxm-share-section">';
    echo '<header class="panel-heading"><h3 class="panel-title"><span class="klxm-share-step">' . $number . '</span>'
        . ($icon !== '' ? '<i class="rex-icon ' . $icon . '" aria-hidden="true"></i> ' : '') . htmlspecialchars($title) . '</h3>'
        . ($help !== '' ? '<p class="klxm-share-section-help">' . $help . '</p>' : '') . '</header>';
    echo '<div class="panel-body">';
};
$closeSection = static function (): void {
    echo '</div></section>';
};
$isEditView = $func === 'edit_share' && $editShareId > 0 && is_array($editShare);
$formTitle = $isEditView
    ? 'Freigabe bearbeiten: ' . (trim((string) ($editShare['title'] ?? '')) !== '' ? (string) $editShare['title'] : '#' . (int) $editShareId)
    : 'Neue Freigabe';

echo '<div class="klxm-share-form">';
echo '<div class="klxm-share-head">';
echo '<a class="btn btn-default btn-sm" href="' . $listUrl . '"><i class="rex-icon fa-arrow-left" aria-hidden="true"></i> Zur Liste</a>';
echo '<h2 class="klxm-share-title">' . htmlspecialchars($formTitle) . '</h2>';
echo '</div>';

$openSection(1, 'Quelle', 'Was soll geteilt werden? Eine Änderung lädt die Seite neu – am besten zuerst festlegen.', 'fa-folder-open');
echo '<form method="get" class="klxm-share-source">';
echo '<input type="hidden" name="page" value="klxm_restricted/shares/list">';
if ($func === 'edit_share' && $editShareId > 0) {
    echo '<input type="hidden" name="func" value="edit_share">';
    echo '<input type="hidden" name="share_id" value="' . (int) $editShareId . '">';
} elseif ($func === 'new_share') {
    echo '<input type="hidden" name="func" value="new_share">';
}
$sourceModes = [
    'category' => ['Ganze Kategorie', 'Alle Dateien einer Medienkategorie – neue Dateien dort sind automatisch dabei.', 'fa-folder'],
    'manual' => ['Dateien einer Kategorie auswählen', 'Einzelne Dateien ankreuzen und in Rubriken ordnen.', 'fa-check-square-o'],
    'categorized' => ['Rubriken frei zusammenstellen', 'Mehrere Rubriken, je Rubrik Dateien aus beliebigen Kategorien oder eine ganze Kategorie.', 'fa-th-list'],
];
echo '<div class="klxm-share-modes" role="radiogroup" aria-label="Quelle">';
foreach ($sourceModes as $modeKey => [$modeLabel, $modeHelp, $modeIcon]) {
    echo '<label class="klxm-share-mode' . ($sourceMode === $modeKey ? ' is-active' : '') . '">'
        . '<input type="radio" name="source_mode" value="' . $modeKey . '"' . ($sourceMode === $modeKey ? ' checked' : '') . ' onchange="this.form.submit();">'
        . '<i class="rex-icon ' . $modeIcon . '" aria-hidden="true"></i> <strong>' . $modeLabel . '</strong>'
        . '<span>' . $modeHelp . '</span></label>';
}
echo '</div>';
if ($sourceMode !== 'categorized') {
    echo '<div class="form-group klxm-share-category">';
    echo '<label for="media_category_id">Medienkategorie</label>';
    echo $categorySelectHtml;
    echo '<p class="help-block"><i class="rex-icon fa-lock" aria-hidden="true"></i> = geschützt. Geteilt werden kann nur aus geschützten Ordnern.</p>';
    echo '</div>';
    if ($selectedCategoryId > 0 && !Media\CategoryProtection::isProtected($selectedCategoryId)) {
        echo rex_view::warning('Dieser Ordner ist <strong>nicht geschützt</strong> – seine Dateien sind ohnehin für alle erreichbar, deshalb kann daraus nicht geteilt werden. '
            . (Media\CategoryProtection::canManage($selectedCategoryId)
                ? '<a href="' . rex_url::backendPage('klxm_restricted/folders', ['category_id' => $selectedCategoryId]) . '">Ordner schützen</a>'
                : 'Bitte jemanden mit dem Recht „Ordner schützen“, ihn zu schützen.'));
    }
}
echo '</form>';
$closeSection();


if ($selectedCategoryId <= 0) {
    echo rex_view::info('Bitte zuerst eine Medienpool-Kategorie waehlen.');
} elseif ($mediaRows === [] && $sourceMode === 'manual') {
    echo rex_view::info('In dieser Kategorie sind noch keine Dateien zum Auswählen. Dateien in den Ordner legen oder oben „Ganze Kategorie“ wählen.');
} else {
    $isEditMode = $editShareId > 0 && is_array($editShare);
    $expiresInputValue = '';
    if ((string) ($defaultFormData['expires_at'] ?? '') !== '') {
        $expiresTs = strtotime((string) $defaultFormData['expires_at']);
        if ($expiresTs !== false) {
            $expiresInputValue = date('Y-m-d\\TH:i', $expiresTs);
        }
    }

    echo '<form method="post">';
    echo '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars($csrf->getValue()) . '">';
    echo '<input type="hidden" name="create_file_share" value="1">';
    echo '<input type="hidden" name="edit_share_id" value="' . ($isEditMode ? (int) $editShareId : 0) . '">';

    if ($isEditMode) {
        $cancelUrl = rex_url::backendController([
            'page' => 'klxm_restricted/shares/list',
            'media_category_id' => $selectedCategoryId,
        ]);
        echo '<div class="alert alert-info">Bearbeitung aktiv für Share #' . (int) $editShareId . '. <a href="' . $cancelUrl . '">Bearbeitung abbrechen</a></div>';
    }

    echo '<input type="hidden" name="share_mode" value="' . htmlspecialchars($shareMode) . '">';

    echo '<input type="hidden" name="source_mode" value="' . htmlspecialchars($sourceMode) . '">';
    echo '<input type="hidden" name="media_category_id" value="' . (int) $selectedCategoryId . '">';

    $openSection(2, 'Dateien', $sourceMode === 'categorized' ? 'Jede Rubrik erscheint als eigener Abschnitt. Dateien über die Auswahl hinzufügen, mit den Pfeilen sortieren.' : ($sourceMode === 'manual' ? 'Dateien ankreuzen und optional einer Rubrik zuordnen (leer = „Allgemein“).' : ''), 'fa-files-o');
    if ($sourceMode === 'manual') {
        echo '<p class="help-block">Datei ankreuzen und optional einen Rubriknamen vergeben. Leer = "Allgemein".</p>';
        echo '<div style="max-height:350px; overflow:auto; border:1px solid #ddd; padding:10px;">';
        $selectedManualFiles = is_array($defaultFormData['manual_files']) ? $defaultFormData['manual_files'] : [];
        $selectedManualGroups = is_array($defaultFormData['manual_groups']) ? $defaultFormData['manual_groups'] : [];
        foreach ($mediaRows as $media) {
            $filename = $media['filename'];
            $displayName = $media['title'] !== '' ? $media['title'] : $filename;
            $isChecked = in_array($filename, $selectedManualFiles, true);
            $groupValue = (string) ($selectedManualGroups[$filename] ?? '');
            echo '<div class="row" style="margin-bottom:8px;">';
            echo '<div class="col-sm-6">';
            echo '<label><input type="checkbox" name="manual_files[]" value="' . htmlspecialchars($filename) . '"' . ($isChecked ? ' checked' : '') . '> ' . htmlspecialchars($displayName) . '</label>';
            echo '<div><small class="text-muted">' . htmlspecialchars($filename) . '</small></div>';
            echo '</div>';
            echo '<div class="col-sm-6">';
            echo '<input class="form-control" type="text" name="manual_groups[' . htmlspecialchars($filename) . ']" placeholder="Rubrik (z.B. Angebote)" value="' . htmlspecialchars($groupValue) . '">';
            echo '</div>';
            echo '</div>';
        }
        echo '</div>';
    } elseif ($sourceMode === 'categorized') {

        $categorizedGroupsData = is_array($defaultFormData['categorized_groups']) ? $defaultFormData['categorized_groups'] : [];
        if ($categorizedGroupsData === []) {
            $categorizedGroupsData = [[
                'name' => '',
                'source' => 'manual',
                'media_category_id' => 0,
                'files' => [],
            ]];
        }

        echo '<div id="klxm-categorized-groups">';

        foreach ($categorizedGroupsData as $groupIndex => $groupData) {
            if (!is_array($groupData)) {
                continue;
            }

            $groupName = htmlspecialchars(trim((string) ($groupData['name'] ?? '')));
            $groupSource = (string) ($groupData['source'] ?? 'manual');
            $groupCategoryId = (int) ($groupData['media_category_id'] ?? 0);
            $groupFiles = [];
            if (isset($groupData['files']) && is_array($groupData['files'])) {
                foreach ($groupData['files'] as $fileName) {
                    if (is_string($fileName) && $fileName !== '') {
                        $groupFiles[] = $fileName;
                    }
                }
            }

            echo '<div class="panel panel-default klxm-categorized-group" data-group-index="' . (int) $groupIndex . '">';
            echo '<div class="panel-body">';
            echo '<div class="row" style="margin-bottom:8px;">';
            echo '<div class="col-sm-4"><label>Rubrik</label><input class="form-control" type="text" name="categorized_group_name[' . (int) $groupIndex . ']" placeholder="z. B. Pressebilder (leer = „Dateien“)" value="' . $groupName . '"></div>';
            echo '<div class="col-sm-3"><label>Quelle</label><select class="form-control klxm-categorized-source" name="categorized_group_source[' . (int) $groupIndex . ']"><option value="manual"' . ($groupSource === 'manual' ? ' selected' : '') . '>Dateien auswählen</option><option value="media_category"' . ($groupSource === 'media_category' ? ' selected' : '') . '>Ganze Medienkategorie</option></select></div>';

            $selectedCategoryOptions = $buildMediaCategoryOptionsSelected(rex_media_category::getRootCategories(false), $groupCategoryId);
            echo '<div class="col-sm-4 klxm-categorized-category-block"' . ($groupSource === 'media_category' ? '' : ' style="display:none;"') . '><label>Medienkategorie</label><select class="form-control selectpicker" data-live-search="true" data-size="8" name="categorized_group_media_category_id[' . (int) $groupIndex . ']"><option value="0">Bitte wählen</option>' . $selectedCategoryOptions . '</select></div>';
            echo '<div class="col-sm-1"><label>&nbsp;</label><button type="button" class="btn btn-default form-control klxm-categorized-remove" title="Rubrik entfernen" aria-label="Rubrik entfernen"><i class="rex-icon fa-trash-o"></i></button></div>';
            echo '</div>';
            echo '<div class="klxm-categorized-manual-block"' . ($groupSource === 'media_category' ? ' style="display:none;"' : '') . '>';
            echo '<label>Dateien (Reihenfolge mit den Pfeilen)</label>';
            $groupMedialistValue = implode(',', $groupFiles);
            echo \rex_var_medialist::getWidget(
                'klxm_categorized_manual_' . (int) $groupIndex,
                'categorized_group_manual_medialist[' . (int) $groupIndex . ']',
                $groupMedialistValue,
                ['category' => $selectedCategoryId]
            );
            echo '<p class="help-block">Besucher können zusätzlich nach Name sortieren.</p>';
            echo '</div>';
            echo '</div>';
            echo '</div>';
        }

        echo '</div>';
        echo '<button type="button" class="btn btn-default" id="klxm-categorized-add"><i class="rex-icon fa-plus"></i> Rubrik hinzufügen</button>';
        echo '<template id="klxm-categorized-template">';
        echo '<div class="panel panel-default klxm-categorized-group" data-group-index="__INDEX__">';
        echo '<div class="panel-body">';
        echo '<div class="row" style="margin-bottom:8px;">';
        echo '<div class="col-sm-4"><label>Rubrik</label><input class="form-control" type="text" name="categorized_group_name[__INDEX__]" placeholder="z. B. Pressebilder (leer = „Dateien“)"></div>';
        echo '<div class="col-sm-3"><label>Quelle</label><select class="form-control klxm-categorized-source" name="categorized_group_source[__INDEX__]"><option value="manual">Dateien auswählen</option><option value="media_category">Ganze Medienkategorie</option></select></div>';
        echo '<div class="col-sm-4 klxm-categorized-category-block" style="display:none;"><label>Medienkategorie</label><select class="form-control selectpicker" data-live-search="true" data-size="8" name="categorized_group_media_category_id[__INDEX__]"><option value="0">Bitte wählen</option>' . $mediaCategoryOptionsHtml . '</select></div>';
        echo '<div class="col-sm-1"><label>&nbsp;</label><button type="button" class="btn btn-default form-control klxm-categorized-remove" title="Rubrik entfernen" aria-label="Rubrik entfernen"><i class="rex-icon fa-trash-o"></i></button></div>';
        echo '</div>';
        echo '<div class="klxm-categorized-manual-block">';
        echo '<label>Dateien (Reihenfolge mit den Pfeilen)</label>';
        echo \rex_var_medialist::getWidget(
            'klxm_categorized_manual___INDEX__',
            'categorized_group_manual_medialist[__INDEX__]',
            '',
            ['category' => $selectedCategoryId]
        );
        echo '<p class="help-block">Besucher können zusätzlich nach Name sortieren.</p>';
        echo '</div>';
        echo '</div>';
        echo '</div>';
        echo '</template>';
    } else {
        $categoryName = ($selectedCategory = rex_media_category::get($selectedCategoryId)) ? $selectedCategory->getName() : '';
        echo '<p class="klxm-share-summary"><i class="rex-icon fa-folder" aria-hidden="true"></i> Alle Dateien aus <strong>' . htmlspecialchars($categoryName) . '</strong> – ' . ($mediaRows === [] ? 'der Ordner ist noch leer' : 'derzeit ' . count($mediaRows) . ' Datei(en)') . '. Neue Dateien in der Kategorie erscheinen automatisch.</p>';

        // Reihenfolge auf der Seite: nach Titel, nach Dateiname oder selbst festgelegt (ziehen oder Pfeile)
        $fileSort = (string) $defaultFormData['file_sort'];
        $orderedRows = BoardShareService::sortShareFiles($mediaRows, BoardShareService::FILE_SORT_MANUAL, (array) $defaultFormData['file_order']);
        $sortOptions = [
            BoardShareService::FILE_SORT_TITLE => ['Nach Titel', 'Automatisch, A–Z. Zahlen am Anfang zählen richtig: „2 …“ vor „10 …“.'],
            BoardShareService::FILE_SORT_FILENAME => ['Nach Dateiname', 'Automatisch nach dem Dateinamen, z. B. 01_…, 02_….'],
            BoardShareService::FILE_SORT_MANUAL => ['Selbst festlegen', 'Dateien mit der Maus an die richtige Stelle ziehen oder mit den Pfeilen verschieben.'],
        ];
        echo '<fieldset class="klxm-file-sort"><legend>Reihenfolge auf der Seite</legend>';
        foreach ($sortOptions as $sortValue => [$sortLabel, $sortHelp]) {
            echo '<div class="radio"><label><input type="radio" name="file_sort" value="' . $sortValue . '"' . ($fileSort === $sortValue ? ' checked' : '') . '> <strong>' . $sortLabel . '</strong> <span class="text-muted">– ' . $sortHelp . '</span></label></div>';
        }
        echo '<div id="klxm-file-order"' . ($fileSort === BoardShareService::FILE_SORT_MANUAL ? '' : ' hidden') . '>';
        if ($orderedRows === []) {
            echo '<p class="help-block">Noch keine Dateien im Ordner. Sobald Dateien darin liegen, könnt ihr sie hier ordnen.</p>';
        } else {
            echo '<ol class="klxm-order-list" aria-describedby="klxm-order-help">';
            foreach ($orderedRows as $orderRow) {
                $orderTitle = $orderRow['title'] !== '' ? $orderRow['title'] : $orderRow['filename'];
                echo '<li class="klxm-order-item" draggable="true" data-file="' . htmlspecialchars($orderRow['filename']) . '">'
                    . '<span class="klxm-order-handle" aria-hidden="true"><i class="rex-icon fa-bars"></i></span>'
                    . '<span class="klxm-order-no" aria-hidden="true"></span>'
                    . '<span class="klxm-order-text"><strong>' . htmlspecialchars($orderTitle) . '</strong> <small class="text-muted">' . htmlspecialchars($orderRow['filename']) . '</small></span>'
                    . '<span class="btn-group klxm-order-tools">'
                    . '<button type="button" class="btn btn-default btn-xs klxm-order-up" aria-label="' . htmlspecialchars($orderTitle) . ' nach oben"><i class="rex-icon fa-arrow-up"></i></button>'
                    . '<button type="button" class="btn btn-default btn-xs klxm-order-down" aria-label="' . htmlspecialchars($orderTitle) . ' nach unten"><i class="rex-icon fa-arrow-down"></i></button>'
                    . '</span></li>';
            }
            echo '</ol>';
            echo '<p id="klxm-order-help" class="help-block">Neue Dateien, die ihr später in den Ordner legt, erscheinen am Ende der Liste.</p>';
            echo '<p class="sr-only" aria-live="polite" id="klxm-order-status"></p>';
        }
        echo '</div>';
        echo '<input type="hidden" name="file_order" id="klxm-file-order-value" value="' . htmlspecialchars((string) json_encode(array_column($orderedRows, 'filename'), JSON_UNESCAPED_UNICODE)) . '">';
        echo '<p class="help-block"><i class="rex-icon fa-info-circle"></i> Die Reihenfolge gilt für die Anzeige auf der Seite. <strong>Im ZIP</strong> hat sie keine Wirkung: Dort ordnet das Programm der Empfänger (Windows, macOS, …) die Dateien selbst, meist nach Dateiname.</p>';
        echo '</fieldset>';
    }
    $closeSection();

    $openSection(3, 'Ausgabe auf der Website', 'Seite mit dem Modul „KLXM Restricted – Dateiablage“, auf der die Dateien erscheinen. Text drumherum pflegt ihr wie gewohnt auf der Seite.', 'fa-globe');
    echo '<div class="klxm-share-online' . ((bool) $defaultFormData['online'] ? ' is-online' : '') . '">'
        . '<label><input type="checkbox" name="share_online" value="1"' . ((bool) $defaultFormData['online'] ? ' checked' : '') . '> <strong>Online – auf der Website sichtbar</strong></label>'
        . '<p class="help-block">Offline sehen Besucher auf der Seite nichts – kein Anfrageformular, keine Dateien –, und Links aus E-Mails funktionieren nicht. Angemeldet seht ihr auf der Seite eine Vorschau. Neue Freigaben starten offline: erst einrichten und prüfen, dann online schalten.</p>'
        . '</div>';

    echo '<div class="row">';
    echo '<div class="col-md-6">';
    echo '<div class="form-group" data-share-mode-article="1">';
    echo '<label for="article_id">Ausgabeseite <span class="klxm-share-required">Pflicht</span></label>';
    echo \rex_var_link::getWidget(1, 'article_id', $selectedArticleId);
    echo '</div>';
    echo '</div>';
    echo '<div class="col-md-6">';
    echo '<div class="form-group">';
    echo '<label for="share_title">Titel</label>';
    echo '<input id="share_title" class="form-control" type="text" name="share_title" maxlength="191" value="' . htmlspecialchars((string) $defaultFormData['title']) . '">';
    echo '</div>';
    echo '</div>';
    echo '</div>';

    echo '<div class="form-group">';
    echo '<label for="share_description">Beschreibung</label>';
    echo '<textarea id="share_description" class="form-control" name="share_description" rows="3">' . htmlspecialchars((string) $defaultFormData['description']) . '</textarea>';
    echo '</div>';

    $closeSection();

    $openSection(4, 'Zugriff und Grenzen', 'Alles optional. Leer = ohne Ablauf, ohne Passwort, ohne Limit.', 'fa-shield');
    echo '<div class="row">';
    echo '<div class="col-md-4">';
    echo '<div class="form-group">';
    echo '<label for="expires_at">Gültig bis</label>';
    echo '<input id="expires_at" class="form-control" type="datetime-local" name="expires_at" value="' . htmlspecialchars($expiresInputValue) . '">';
    echo '</div>';
    echo '</div>';

    echo '<div class="col-md-4">';
    echo '<div class="form-group">';
    echo '<label for="share_password">Passwort</label>';
    echo '<input id="share_password" class="form-control" type="text" name="share_password">';
    if ($isEditMode) {
        echo '<div class="checkbox" style="margin-top:8px;"><label><input type="checkbox" name="clear_password" value="1"> Vorhandenes Passwort entfernen</label></div>';
        echo '<p class="help-block">Leer lassen = vorhandenes Passwort bleibt unverändert.</p>';
    }
    echo '</div>';
    echo '</div>';

    echo '<div class="col-md-4">';
    echo '<div class="form-group">';
    echo '<label for="max_downloads">Downloads insgesamt</label>';
    echo '<input id="max_downloads" class="form-control" type="number" min="0" step="1" name="max_downloads" placeholder="0 = unbegrenzt" value="' . htmlspecialchars((string) $defaultFormData['max_downloads']) . '">';
    echo '<p class="help-block">Für die ganze Freigabe, Einzel- und ZIP-Downloads zusammen. 0 = unbegrenzt.</p>';
    echo '</div>';
    echo '</div>';
    echo '</div>';

    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Kontingent je Datei</strong></div>';
    echo '<div class="panel-body">';
    echo '<p class="help-block">Nur für <strong>diese</strong> Freigabe: zeilenweise via Mediapool-Picker wählen und Anzahl setzen. Ist das Kontingent erreicht, wird die Datei im Frontend nicht mehr zum Download angeboten.</p>';
    echo '<p class="help-block"><i class="rex-icon fa-info-circle"></i> Soll eine Datei <strong>insgesamt</strong> nur begrenzt oft geladen werden (über alle Freigaben, auch in ZIPs), das Kontingent an der Datei festlegen: in mediaplace im Detailfenster oder unter <a href="' . rex_url::backendPage('klxm_restricted/shares/quotas') . '">Download-Kontingente</a>. Es gilt dann automatisch in jeder Freigabe; meist braucht ihr hier nichts einzutragen.</p>';

    $limitRows = is_array($defaultFormData['file_download_limit_rows']) ? $defaultFormData['file_download_limit_rows'] : [];

    echo '<div id="klxm-file-limit-rows">';

    foreach ($limitRows as $rowIndex => $limitRow) {
        $medialistValue = is_array($limitRow) ? (string) ($limitRow['medialist'] ?? '') : '';
        $maxValue = is_array($limitRow) ? (string) ($limitRow['max'] ?? '') : '';
        $widgetId = (string) (97000 + (int) $rowIndex);

        echo '<div class="row klxm-file-limit-row" data-row-index="' . (int) $rowIndex . '" style="margin-bottom:8px;">';
        echo '<div class="col-sm-9">' . \rex_var_medialist::getWidget(
            $widgetId,
            'file_limit_medialist[' . $rowIndex . ']',
            $medialistValue,
            ['category' => $selectedCategoryId]
        ) . '</div>';
        echo '<div class="col-sm-2"><input class="form-control" type="number" min="1" step="1" name="file_limit_value[' . $rowIndex . ']" placeholder="Max" value="' . htmlspecialchars($maxValue) . '"></div>';
        echo '<div class="col-sm-1"><button type="button" class="btn btn-default form-control klxm-file-limit-remove" title="Zeile entfernen" aria-label="Zeile entfernen"><i class="rex-icon fa-trash-o"></i></button></div>';
        echo '</div>';
    }

    echo '</div>';
    echo '<button type="button" class="btn btn-default" id="klxm-file-limit-add">Zeile hinzufügen</button>';

    echo '<template id="klxm-file-limit-template">';
    echo '<div class="row klxm-file-limit-row" data-row-index="__INDEX__" style="margin-bottom:8px;">';
    echo '<div class="col-sm-9">' . \rex_var_medialist::getWidget(
        '97000__INDEX__',
        'file_limit_medialist[__INDEX__]',
        '',
        ['category' => $selectedCategoryId]
    ) . '</div>';
    echo '<div class="col-sm-2"><input class="form-control" type="number" min="1" step="1" name="file_limit_value[__INDEX__]" placeholder="Max"></div>';
    echo '<div class="col-sm-1"><button type="button" class="btn btn-default form-control klxm-file-limit-remove" title="Zeile entfernen" aria-label="Zeile entfernen"><i class="rex-icon fa-trash-o"></i></button></div>';
    echo '</div>';
    echo '</template>';

    echo '<p class="help-block">Hinweis: Wenn im Picker mehrere Dateien gewählt sind, gilt der Max-Wert für alle ausgewählten Dateien dieser Zeile.</p>';
    echo '</div>';
    echo '</div>';

    echo '<div class="checkbox">';
    echo '<label><input type="checkbox" name="allow_zip" value="1"' . ((bool) $defaultFormData['allow_zip'] ? ' checked' : '') . '> ZIP-Downloads anbieten (alle, ausgewählte oder einzelne Dateien als ZIP)</label>';
    echo '</div>';

    $closeSection();

    $openSection(5, 'Rechtliches', 'Optional. Links unter der Freigabe und dem Anfrageformular – z. B. für Kunden, Partner oder Presse. Seite wählen oder Adresse eintragen; die Adresse hat Vorrang.', 'fa-balance-scale');
    $legalWidgetId = 11;
    foreach (['imprint' => 'Impressum', 'privacy' => 'Datenschutzerklärung', 'terms' => 'AGB / Nutzungsbedingungen'] as $legalKey => $legalLabel) {
        $legalValue = (string) $defaultFormData['legal_' . $legalKey];
        $legalArticleId = 1 === preg_match('~^redaxo://(\d+)$~', $legalValue, $legalMatch) ? (int) $legalMatch[1] : 0;
        $legalUrlValue = $legalArticleId > 0 ? '' : $legalValue;
        echo '<div class="row">';
        echo '<div class="col-md-6"><div class="form-group"><label>' . $legalLabel . ' – Seite</label>' . \rex_var_link::getWidget($legalWidgetId++, 'legal_' . $legalKey . '_article', $legalArticleId) . '</div></div>';
        echo '<div class="col-md-6"><div class="form-group"><label for="legal_' . $legalKey . '_url">… oder Adresse</label><input id="legal_' . $legalKey . '_url" class="form-control" type="text" name="legal_' . $legalKey . '_url" placeholder="https://…" value="' . htmlspecialchars($legalUrlValue) . '"></div></div>';
        echo '</div>';
    }
    echo '<div class="checkbox">';
    echo '<label><input type="checkbox" name="legal_terms_required" value="1"' . ((bool) $defaultFormData['legal_terms_required'] ? ' checked' : '') . '> AGB vor dem Zugriff bestätigen lassen (einmal je Sitzung, gilt auch für Downloads)</label>';
    echo '</div>';

    $closeSection();

    $openSection(6, 'Anfrageformular', 'Wer die Seite ohne Freigabelink öffnet, kann hier eine Freigabe anfordern und bekommt einen persönlichen Link per E-Mail.', 'fa-envelope-o');
    echo '<div class="checkbox">';
    echo '<label><input type="checkbox" name="request_enabled" value="1"' . ((bool) $defaultFormData['request_enabled'] ? ' checked' : '') . '> Anfrageformular anbieten</label>';
    echo '</div>';

    echo '<div class="form-group" style="max-width:320px;">';
    echo '<label for="request_valid_days">Persönlicher Link gültig (Tage)</label>';
    echo '<input id="request_valid_days" class="form-control" type="number" min="1" max="60" name="request_valid_days" value="' . (int) $defaultFormData['request_valid_days'] . '">';
    echo '<p class="help-block">So lange gilt der Link, den Anfragende per E-Mail bekommen.</p>';
    echo '</div>';

    echo '<div class="form-group">';
    echo '<label for="request_intro_text">Hinweistext über dem Anfrageformular</label>';
    echo '<textarea id="request_intro_text" class="form-control" name="request_intro_text" rows="2">' . htmlspecialchars((string) $defaultFormData['request_intro_text']) . '</textarea>';
    echo '';
    echo '</div>';

    echo '<div class="panel panel-default">';
    echo '<div class="panel-heading"><strong>Zusätzliche Felder</strong> <small class="text-muted">– optional, meist nicht nötig</small></div>';
    echo '<div class="panel-body">';
    echo '<p class="help-block">Die E-Mail-Adresse wird immer abgefragt. Hier könnt ihr <strong>weitere Angaben zur Person</strong> abfragen, z. B. Name oder Firma. '
        . 'Sie stehen bei der einzelnen Anfrage unter „Statistik und Anfragen“ und werden <strong>zusammen mit der E-Mail-Adresse gelöscht</strong>, wenn die Frist abgelaufen ist. '
        . '<strong>Nicht für die Statistik</strong> – Fragen für die Auswertung (z. B. Institution, Anlass) gehören in Schritt 7.</p>';
    echo '<div id="klxm-request-fields">';

    $requestFieldRows = is_array($defaultFormData['request_fields']) ? $defaultFormData['request_fields'] : [];
    $requestTypeLabels = ['text' => 'Textzeile', 'textarea' => 'Textfeld', 'select' => 'Auswahlliste', 'radio' => 'Ankreuzen', 'checkbox' => 'Häkchen', 'rating' => 'Sterne 1–5'];

    foreach ($requestFieldRows as $requestFieldRow) {
        $rowKey = htmlspecialchars((string) ($requestFieldRow['key'] ?? ''));
        $rowLabel = htmlspecialchars((string) ($requestFieldRow['label'] ?? ''));
        $rowType = (string) ($requestFieldRow['type'] ?? 'text');
        $rowRequired = (string) ($requestFieldRow['required'] ?? '0');
        $rowOptions = htmlspecialchars((string) ($requestFieldRow['options'] ?? ''));
        $hasOptions = in_array($rowType, ['select', 'radio'], true);

        echo '<div class="row klxm-request-row" style="margin-bottom:8px;">';
        echo '<input type="hidden" name="request_field_key[]" value="' . $rowKey . '">';
        echo '<div class="col-sm-4"><input class="form-control" type="text" name="request_field_label[]" placeholder="Beschriftung, z. B. Name" aria-label="Beschriftung" value="' . $rowLabel . '"></div>';
        echo '<div class="col-sm-3"><select class="form-control klxm-request-type" name="request_field_type[]" aria-label="Art">';
        foreach ($requestTypeLabels as $typeValue => $typeLabel) {
            echo '<option value="' . $typeValue . '"' . ($rowType === $typeValue ? ' selected' : '') . '>' . $typeLabel . '</option>';
        }
        echo '</select></div>';
        echo '<div class="col-sm-2"><input class="form-control klxm-request-options" type="text" name="request_field_options[]" placeholder="Antworten: A|B|C" aria-label="Antworten, mit | getrennt" value="' . $rowOptions . '"' . ($hasOptions ? '' : ' hidden') . '></div>';
        echo '<div class="col-sm-2"><select class="form-control" name="request_field_required[]" aria-label="Pflicht">';
        echo '<option value="0"' . ($rowRequired === '0' ? ' selected' : '') . '>Optional</option>';
        echo '<option value="1"' . ($rowRequired === '1' ? ' selected' : '') . '>Pflicht</option>';
        echo '</select></div>';
        echo '<div class="col-sm-1"><button type="button" class="btn btn-default klxm-request-remove" title="Feld entfernen" aria-label="Feld entfernen"><i class="rex-icon fa-trash-o"></i></button></div>';
        echo '</div>';
    }

    echo '</div>';
    echo '<button type="button" class="btn btn-default" id="klxm-request-add-row"><i class="rex-icon fa-plus"></i> Feld hinzufügen</button>';
    echo '</div>';
    echo '</div>';

    $closeSection();

    $openSection(7, 'Statistik-Angaben', 'Optional. Ein paar Fragen, z. B. nach Institution oder Anlass. Downloads werden mit den Angaben verknüpft und unter „Statistik und Anfragen“ ausgewertet – ohne E-Mail-Adresse, auch nach der Anonymisierung.', 'fa-bar-chart');
    $surveyMode = (int) $defaultFormData['survey_enabled'];
    $surveyModes = [
        0 => ['Nicht fragen', ''],
        2 => ['Im Anfrageformular – Pflicht', 'Die Fragen stehen im Anfrageformular unter der E-Mail-Adresse und müssen beantwortet werden. Erst dann geht der Link raus. Nur mit Anfrageformular (Schritt 6). Wer den Link direkt von euch bekommt (ohne Anfrage), wird freiwillig vor den Dateien gefragt.'],
        1 => ['Vor den Dateien – freiwillig', 'Ein kurzer Fragebogen, bevor die Dateien erscheinen. „Überspringen“ ist immer möglich, gefragt wird einmal je Sitzung.'],
    ];
    echo '<div class="form-group">';
    foreach ($surveyModes as $modeValue => [$modeLabel, $modeHelp]) {
        echo '<div class="radio"><label><input type="radio" name="survey_enabled" value="' . $modeValue . '"' . ($surveyMode === $modeValue ? ' checked' : '') . '> <strong>' . $modeLabel . '</strong>'
            . ($modeHelp !== '' ? '<br><span class="text-muted">' . $modeHelp . '</span>' : '') . '</label></div>';
    }
    echo '</div>';
    echo '<div class="form-group"><label for="survey_intro">Einleitung</label> <small class="text-muted">– steht über den Fragen</small>';
    echo '<textarea id="survey_intro" class="form-control" name="survey_intro" rows="2" placeholder="Zu statistischen Zwecken fragen wir freiwillig ein paar Angaben ab. Sie werden nur zusammengefasst ausgewertet.">' . htmlspecialchars((string) $defaultFormData['survey_intro']) . '</textarea></div>';
    // Fragen-Baukasten: eine Karte je Frage
    $surveyCard = static function (string $index, string $label, array $options): string {
        $isChoice = $label === '' || $options !== [];
        $html = '<div class="panel panel-default klxm-survey-card" data-index="' . $index . '"><div class="panel-body">';
        $html .= '<div class="klxm-survey-card-head"><span class="klxm-survey-no"></span>';
        $html .= '<input class="form-control" type="text" name="survey_q[' . $index . '][label]" value="' . htmlspecialchars($label) . '" placeholder="Frage, z. B. In welcher Institution sind Sie tätig?" aria-label="Frage">';
        $html .= '<div class="btn-group klxm-survey-tools">'
            . '<button type="button" class="btn btn-default klxm-survey-up" title="Nach oben" aria-label="Frage nach oben"><i class="rex-icon fa-arrow-up"></i></button>'
            . '<button type="button" class="btn btn-default klxm-survey-down" title="Nach unten" aria-label="Frage nach unten"><i class="rex-icon fa-arrow-down"></i></button>'
            . '<button type="button" class="btn btn-default klxm-survey-remove" title="Frage löschen" aria-label="Frage löschen"><i class="rex-icon fa-trash-o"></i></button>'
            . '</div></div>';
        $html .= '<div class="klxm-survey-type">'
            . '<label class="radio-inline"><input type="radio" name="survey_q[' . $index . '][type]" value="choice"' . ($isChoice ? ' checked' : '') . '> Antworten zur Ankreuzen</label>'
            . '<label class="radio-inline"><input type="radio" name="survey_q[' . $index . '][type]" value="text"' . ($isChoice ? '' : ' checked') . '> Freie Antwort (Textfeld)</label>'
            . '</div>';
        $html .= '<div class="klxm-survey-options"' . ($isChoice ? '' : ' hidden') . '><label>Antworten – <span class="text-muted">eine je Zeile</span></label>'
            . '<textarea class="form-control" name="survey_q[' . $index . '][options]" rows="' . max(4, min(14, count($options) + 1)) . '" placeholder="Schule&#10;Kita&#10;Verein&#10;Sonstige">' . htmlspecialchars(implode("\n", $options)) . '</textarea></div>';
        $html .= '</div></div>';

        return $html;
    };
    $surveyParsed = BoardShareService::surveyQuestions(['survey_questions' => (string) $defaultFormData['survey_questions']]);
    echo '<input type="hidden" name="survey_builder" value="1">';
    echo '<div class="form-group"><label>Fragen</label>';
    echo '<div id="klxm-survey-builder">';
    foreach ($surveyParsed === [] ? [['label' => '', 'options' => []]] : $surveyParsed as $surveyIndex => $surveyQuestion) {
        echo $surveyCard((string) $surveyIndex, $surveyQuestion['label'], $surveyQuestion['options']);
    }
    echo '</div>';
    echo '<template id="klxm-survey-template">' . $surveyCard('__INDEX__', '', []) . '</template>';
    echo '<button type="button" class="btn btn-default" id="klxm-survey-add"><i class="rex-icon fa-plus"></i> Frage hinzufügen</button>';
    echo '<p class="help-block">Im Anfrageformular müssen alle Fragen beantwortet werden, vor den Dateien sind sie freiwillig. Bei Auswahl kann nur eine Antwort gewählt werden; „Sonstige“ einfach als letzte Antwort eintragen. Bis 8 Antworten stehen untereinander, mehr erscheinen als Liste zum Aufklappen. Das Land wird zusätzlich erfasst, wenn der Server es mitliefert – IP-Adressen werden nicht gespeichert.</p></div>';
    $closeSection();

    echo '<div style="margin-top:15px;">';
    echo '<div class="klxm-share-actions">';
    echo '<button type="submit" class="btn btn-save">' . ($isEditMode ? 'Änderungen speichern' : 'Freigabe erstellen') . '</button>';
    echo ' <a class="btn btn-default" href="' . $listUrl . '">Abbrechen</a>';
    echo '</div>';
    echo '</div>';
    echo '</form>';
}

echo '</div>';
}

// Während des Bearbeitens nur das Formular zeigen – die Liste ist einen Klick entfernt („Zur Liste“)
if ($createdShareUrl !== '') {
    echo '<section class="panel panel-success klxm-share-created">';
    echo '<header class="panel-heading"><h3 class="panel-title"><i class="rex-icon fa-check" aria-hidden="true"></i> Freigabe erstellt</h3></header>';
    echo '<div class="panel-body">';
    echo '<label for="klxm-created-link">Freigabelink – an die Empfänger weitergeben</label>';
    echo '<div class="input-group"><input id="klxm-created-link" class="form-control" type="text" readonly value="' . htmlspecialchars($createdShareUrl) . '" onfocus="this.select()">';
    echo '<span class="input-group-btn"><button type="button" class="btn btn-primary klxm-copy-share-link" data-link="' . htmlspecialchars($createdShareUrl) . '"><i class="rex-icon fa-clipboard" aria-hidden="true"></i> Link kopieren</button>';
    echo '<a class="btn btn-default" href="' . htmlspecialchars($createdShareUrl) . '" target="_blank" rel="noopener"><i class="rex-icon fa-external-link" aria-hidden="true"></i> Öffnen</a></span></div>';
    if (!$createdShareOnline) {
        echo '<p class="help-block"><i class="rex-icon fa-eye-slash" aria-hidden="true"></i> Die Freigabe ist noch <strong>offline</strong>: Besucher sehen auf der Seite nichts, der Link funktioniert noch nicht. Angemeldet seht ihr eine Vorschau. Wenn alles passt, in der Liste unten <strong>Online schalten</strong>.</p>';
    }
    echo '</div></section>';
}

if (!$showForm) {
echo '<div class="panel panel-default">';
echo '<div class="panel-heading clearfix">';
echo '<h3 class="panel-title pull-left" style="margin-top:8px;">Bestehende Dateifreigaben</h3>';
echo '<div class="pull-right"><a class="btn btn-primary btn-sm" href="' . $newShareUrl . '">Neue Freigabe</a></div>';
echo '</div>';
echo '<div class="panel-body">';

if ($shares === []) {
    echo rex_view::info('Noch keine Dateifreigaben vorhanden.');
} else {
    echo '<div class="table-responsive">';
    echo '<table class="table table-striped table-hover table-condensed">';
    echo '<thead><tr>';
    echo '<th>ID</th><th>Freigabe</th><th>Status</th><th>Gültigkeit</th><th>Downloads</th><th>Statistik</th><th>Link</th><th>Aktion</th>';
    echo '</tr></thead><tbody>';
    $statsModalsHtml = '';

    foreach ($shares as $share) {
        $articleId = (int) ($share['article_id'] ?? 0);
        $article = $articleId > 0 ? rex_article::get($articleId) : null;
        $articleLabel = $article ? $article->getName() . ' [' . $articleId . ']' : (string) $articleId;

        $deleteUrl = rex_url::backendController(array_merge([
            'page' => 'klxm_restricted/shares/list',
            'func' => 'delete_share',
            'share_id' => (int) $share['id'],
            'media_category_id' => $selectedCategoryId,
            'source_mode' => $sourceMode,
        ], $csrf->getUrlParams()));

        $editUrl = rex_url::backendController([
            'page' => 'klxm_restricted/shares/list',
            'func' => 'edit_share',
            'share_id' => (int) $share['id'],
            'media_category_id' => (int) ($share['media_category_id'] ?? 0),
            'source_mode' => (string) ($share['source_mode'] ?? 'category'),
        ]);

        $tokenPlain = trim((string) ($share['token_plain'] ?? ''));
        $shareUrl = '';
        $shareModeRow = 'article';
        $shareIdRow = (int) ($share['id'] ?? 0);
        if ($tokenPlain !== '') {
            $relative = BoardShareService::buildPublicShareUrl($shareModeRow, $articleId, $tokenPlain);
            $shareUrl = rtrim((string) rex::getServer(), '/') . $relative;
        }
        // Schnell-Link: eigene Seite, eigene Bearbeitung
        $isQuick = ($share['share_mode'] ?? '') === BoardShareService::QUICK_MODE;
        if ($isQuick) {
            $editUrl = rex_url::backendController(['page' => 'klxm_restricted/shares/quick', 'share_id' => $shareIdRow]);
            $shareUrl = $tokenPlain !== '' ? BoardShareService::quickShareUrl($tokenPlain) : '';
        }

        $statsUrl = rex_url::backendController([
            'page' => 'klxm_restricted/shares/stats',
            'share_id' => $shareIdRow,
        ]);

        $eventDownloads = (int) ($downloadEventsByShare[$shareIdRow] ?? 0);
        $topFile = $topFileByShare[$shareIdRow] ?? null;
        $topCategory = $topCategoryByShare[$shareIdRow] ?? null;

        $topFileText = '-';
        if (is_array($topFile) && (string) ($topFile['filename'] ?? '') !== '') {
            $topFileText = (string) $topFile['filename'] . ' (' . (int) ($topFile['downloads'] ?? 0) . ')';
        }

        $topCategoryText = '-';
        if (is_array($topCategory)) {
            $categoryId = (int) ($topCategory['category_id'] ?? 0);
            if ($categoryId > 0) {
                $category = rex_media_category::get($categoryId);
                $categoryName = $category ? $category->getName() : ('Kategorie #' . $categoryId);
                $topCategoryText = $categoryName . ' (' . (int) ($topCategory['downloads'] ?? 0) . ')';
            }
        }

        $statsModalId = 'klxm-share-stats-modal-' . $shareIdRow;
        $downloadText = (int) ($share['download_count'] ?? 0)
            . (((($share['max_downloads'] ?? null) !== null && (string) ($share['max_downloads'] ?? '') !== '') ? ' / ' . (int) $share['max_downloads'] : ''));
        $statsSummary = 'Events: ' . $eventDownloads
            . ' | Top-Datei: ' . $topFileText
            . ' | Top-Kategorie: ' . $topCategoryText;

        echo '<tr>';
        echo '<td>' . (int) $share['id'] . '</td>';
        echo '<td>';
        echo '<strong>' . htmlspecialchars((string) ($share['title'] ?? '')) . '</strong><br>';
        echo '<small class="text-muted">'
            . ($isQuick
                ? '<i class="rex-icon fa-link"></i> Schnell-Link · ' . count(BoardShareService::filesOfShare($share)) . ' Datei(en)' . ((string) ($share['password_hash'] ?? '') !== '' ? ' · mit Passwort' : '') . ((int) ($share['status'] ?? 0) !== 1 ? ' · deaktiviert' : '')
                : 'Seitengebunden'
                    . ' | '
                    . htmlspecialchars((string) ($share['source_mode'] ?? ''))
                    . ' | Kat. ' . (int) ($share['media_category_id'] ?? 0)
                    . ' | ' . htmlspecialchars($articleLabel))
            . '</small>';
        echo '</td>';
        $isOnline = (int) ($share['status'] ?? 0) === 1;
        $toggleUrl = rex_url::backendController(array_merge([
            'page' => 'klxm_restricted/shares/list',
            'func' => 'toggle_status',
            'share_id' => (int) $share['id'],
        ], $csrf->getUrlParams()));
        echo '<td style="white-space:nowrap">'
            . ($isOnline
                ? '<span class="label label-success"><i class="rex-icon fa-eye" aria-hidden="true"></i> online</span>'
                : '<span class="label label-default"><i class="rex-icon fa-eye-slash" aria-hidden="true"></i> offline</span>')
            . (BoardShareService::isExpired($share) ? ' <span class="label label-warning">abgelaufen</span>' : '')
            . '<br><a class="btn btn-xs ' . ($isOnline ? 'btn-default' : 'btn-success') . '" style="margin-top:4px" href="' . $toggleUrl . '"'
            . ($isOnline ? ' data-confirm="Offline nehmen? Besucher sehen dann nichts mehr, Links aus E-Mails funktionieren nicht mehr."' : '')
            . '>' . ($isOnline ? 'Offline nehmen' : 'Online schalten') . '</a></td>';
        echo '<td>';
        echo '<small>';
        echo 'Ablauf: ' . htmlspecialchars((string) ($share['expires_at'] ?? '-')) . '<br>';
        echo 'Anfrage: ' . ((int) ($share['request_enabled'] ?? 0) === 1 ? 'ja (' . (int) ($share['request_valid_days'] ?? 0) . ' Tage)' : 'nein');
        echo '</small>';
        echo '</td>';
        echo '<td>' . $downloadText . '<br><small class="text-muted">ZIP ' . ((int) ($share['allow_zip'] ?? 0) === 1 ? 'ja' : 'nein') . '</small></td>';
        echo '<td>';
        echo '<button type="button" class="btn btn-xs btn-default" data-toggle="modal" data-target="#' . $statsModalId . '" title="' . htmlspecialchars($statsSummary) . '">Stats</button> ';
        echo '<a class="btn btn-xs btn-link klxm-stats-detail-link" data-open-parent="1" target="_blank" rel="noopener noreferrer" href="' . $statsUrl . '">Detail</a>';
        echo '</td>';

        if ($shareUrl !== '') {
            echo '<td>';
            echo '<button type="button" class="btn btn-xs btn-default klxm-copy-share-link" data-link="' . htmlspecialchars($shareUrl) . '" title="Freigabelink kopieren">Link kopieren</button>';
            echo '</td>';
        } else {
            echo '<td><span class="text-muted">Kein Link verfuegbar</span></td>';
        }

        echo '<td><a class="btn btn-xs btn-primary" href="' . $editUrl . '">Bearbeiten</a> <a class="btn btn-xs btn-danger" href="' . $deleteUrl . '" onclick="return confirm(\'Freigabe wirklich loeschen?\');">Löschen</a></td>';
        echo '</tr>';

        $statsModalsHtml .= '<div class="modal fade" id="' . $statsModalId . '" tabindex="-1" role="dialog" aria-labelledby="' . $statsModalId . '-title">'
            . '<div class="modal-dialog" role="document">'
            . '<div class="modal-content">'
            . '<div class="modal-header">'
            . '<button type="button" class="close" data-dismiss="modal" aria-label="Schließen"><span aria-hidden="true">&times;</span></button>'
            . '<h4 class="modal-title" id="' . $statsModalId . '-title">Statistik Share #' . $shareIdRow . '</h4>'
            . '</div>'
            . '<div class="modal-body">'
            . '<p><strong>Titel:</strong> ' . htmlspecialchars((string) ($share['title'] ?? '')) . '</p>'
            . '<ul class="list-unstyled">'
            . '<li><strong>Events:</strong> ' . $eventDownloads . '</li>'
            . '<li><strong>Top-Datei:</strong> ' . htmlspecialchars($topFileText) . '</li>'
            . '<li><strong>Top-Kategorie:</strong> ' . htmlspecialchars($topCategoryText) . '</li>'
            . '<li><strong>Erstellt von:</strong> ' . htmlspecialchars((string) ($share['created_by'] ?? '')) . '</li>'
            . '</ul>'
            . '</div>'
            . '<div class="modal-footer">'
            . '<a class="btn btn-primary" href="' . $statsUrl . '">Zur Detailstatistik</a>'
            . '<button type="button" class="btn btn-default" data-dismiss="modal">Schließen</button>'
            . '</div>'
            . '</div>'
            . '</div>'
            . '</div>';
    }

    echo '</tbody></table>';
    echo $statsModalsHtml;
    echo '</div>';
}

echo '</div>';
echo '</div>';
}
