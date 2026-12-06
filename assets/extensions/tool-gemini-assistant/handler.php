<?php
/**
 * Standalone Qwiki - Gemini AI Assistant Extension Handler
 * 
 * Provides outbound Gemini LLM integration for:
 * - Social media OpenGraph / Twitter metadata generation
 * - Tag & taxonomy suggestions
 * - Social post drafting (LinkedIn, X, Slack)
 * - Executive TL;DR & Markdown summaries
 * - Secure BYOK API Key configuration
 */

use Qwiki\Core\Auth;
use Qwiki\Core\Config;
use Qwiki\Core\Navigation;

if (!class_exists('Qwiki\Core\Navigation') && file_exists(dirname(__DIR__, 3) . '/lib/Core/Navigation.php')) {
    require_once dirname(__DIR__, 3) . '/lib/Core/Navigation.php';
}

if (!Auth::isViewer() && !Auth::isAdmin()) {
    if (!headers_sent()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    return;
}

$baseDir = Config::getBaseDir();
$action = $action ?? ($_REQUEST['action'] ?? '');
$isDemo = Config::isDemoMode();
$params = array_merge($_GET, $_POST, is_array($requestData ?? null) ? $requestData : []);

if (!function_exists('gemini_json_reply')) {
    function gemini_json_reply(array $data, int $status = 200) {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (php_sapi_name() !== 'cli') {
            exit;
        }
    }
}

if (!function_exists('gemini_get_resolved_config')) {
    function gemini_get_resolved_config(?string $username = null): array {
        $config = Config::load();
        $geminiConfig = $config['gemini'] ?? [];

        $currentUser = Auth::getCurrentUser();
        if ($username === null && !empty($currentUser['username'])) {
            $username = $currentUser['username'];
        }

        // 1. Site default key and model (from env var or qwiki.json)
        $envKey = getenv('GEMINI_API_KEY') ?: getenv('QWIKI_GEMINI_API_KEY');
        $isEnvKey = !empty($envKey);
        $siteKey = $isEnvKey ? trim($envKey) : trim($geminiConfig['apiKey'] ?? '');
        $siteModel = trim($geminiConfig['model'] ?? 'gemini-3.8-flash');
        if (empty($siteModel)) {
            $siteModel = 'gemini-3.8-flash';
        }

        // 2. User personal key and model (from users.json)
        $userRecord = !empty($username) ? Auth::getUser($username) : null;
        $userKey = trim($userRecord['geminiApiKey'] ?? '');
        $userModel = trim($userRecord['geminiModel'] ?? '');

        $hasUserKey = !empty($userKey);
        $hasSiteKey = !empty($siteKey);

        // 3. Precedence: User Key Override > Site Default Key
        $effectiveKey = $hasUserKey ? $userKey : $siteKey;
        $effectiveModel = ($hasUserKey && !empty($userModel)) ? $userModel : $siteModel;

        $keySource = 'none';
        if ($hasUserKey) {
            $keySource = 'user';
        } elseif ($isEnvKey) {
            $keySource = 'env';
        } elseif ($hasSiteKey) {
            $keySource = 'site';
        }

        return [
            // Effective resolved values for outbound LLM calls (backward compatible):
            'apiKey' => $effectiveKey,
            'model' => $effectiveModel,
            'hasKey' => !empty($effectiveKey),
            'maskedKey' => !empty($effectiveKey) ? (substr($effectiveKey, 0, 6) . '••••••••••••' . substr($effectiveKey, -4)) : '',
            'keySource' => $keySource, // 'user' | 'site' | 'env' | 'none'

            // User-specific details:
            'username' => $username,
            'hasUserKey' => $hasUserKey,
            'maskedUserKey' => $hasUserKey ? (substr($userKey, 0, 6) . '••••••••••••' . substr($userKey, -4)) : '',
            'userModel' => $userModel,

            // Site default details:
            'hasSiteKey' => $hasSiteKey,
            'maskedSiteKey' => $hasSiteKey ? (substr($siteKey, 0, 6) . '••••••••••••' . substr($siteKey, -4)) : '',
            'siteModel' => $siteModel,
            'isEnvKey' => $isEnvKey,
            'isAdmin' => Auth::isAdmin(),
            'isDemo' => Config::isDemoMode()
        ];
    }
}

if (!function_exists('gemini_curl_request')) {
    function gemini_curl_request(string $url, array $headers, ?string $jsonPayload = null, int $timeout = 45): array {
        $attempt = function (?int $ipResolve) use ($url, $headers, $jsonPayload, $timeout): array {
            $ch = curl_init();
            $opts = [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            ];
            if ($jsonPayload !== null) {
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = $jsonPayload;
            }
            if ($ipResolve !== null) {
                $opts[CURLOPT_IPRESOLVE] = $ipResolve;
            }
            curl_setopt_array($ch, $opts);
            $response = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErrno = curl_errno($ch);
            $curlError = curl_error($ch);
            curl_close($ch);
            return [
                'response' => $response,
                'httpCode' => $httpCode,
                'errno' => $curlErrno,
                'error' => $curlError,
            ];
        };

        $res = $attempt(null);
        // Retry over IPv4 if default (IPv6-first) timed out or failed to connect
        if ($res['error'] !== '' && in_array($res['errno'], [7, 28], true) && defined('CURL_IPRESOLVE_V4')) {
            $retry = $attempt(CURL_IPRESOLVE_V4);
            if ($retry['error'] === '' || $retry['httpCode'] > 0) {
                return $retry;
            }
        }
        return $res;
    }
}

if (!function_exists('gemini_list_models')) {
    /**
     * Queries Google Gemini ModelService.ListModels to retrieve models available to this key
     */
    function gemini_list_models(string $apiKey): array {
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'API key is missing.', 'models' => []];
        }

        $versions = ['v1beta', 'v1'];
        $lastError = '';

        foreach ($versions as $ver) {
            $url = "https://generativelanguage.googleapis.com/{$ver}/models?key=" . urlencode($apiKey);

            $curlRes = gemini_curl_request(
                $url,
                [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $apiKey,
                    'User-Agent: Standalone-Qwiki-Gemini-Assistant/1.0'
                ],
                null,
                15
            );
            $response = $curlRes['response'];
            $httpCode = $curlRes['httpCode'];
            $curlError = $curlRes['error'];

            if ($curlError) {
                $lastError = 'Connection failed: ' . $curlError;
                continue;
            }

            $resData = json_decode($response, true);

            if ($httpCode === 200 && !empty($resData['models']) && is_array($resData['models'])) {
                $availableModels = [];
                foreach ($resData['models'] as $m) {
                    $rawName = $m['name'] ?? '';
                    $cleanName = preg_replace('#^models/#', '', $rawName);
                    $methods = $m['supportedGenerationMethods'] ?? $m['supported_actions'] ?? [];
                    // Keep models that support generateContent
                    if (in_array('generateContent', $methods) || empty($methods)) {
                        $availableModels[] = [
                            'id' => $cleanName,
                            'name' => $m['displayName'] ?? $cleanName,
                            'description' => $m['description'] ?? ''
                        ];
                    }
                }
                return ['success' => true, 'models' => $availableModels, 'api_version' => $ver];
            }

            if (!empty($resData['error']['message'])) {
                $lastError = $resData['error']['message'];
            }
        }

        return ['success' => false, 'error' => $lastError ?: 'No models returned from Gemini API.', 'models' => []];
    }
}

if (!function_exists('gemini_call_api')) {
    function gemini_call_api(string $apiKey, string $model, array $contents, ?array $generationConfig = null): array {
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'Gemini API key is not configured. Please add your key in AI Assistant Settings.'];
        }

        $payload = ['contents' => $contents];
        if (!empty($generationConfig)) {
            $payload['generationConfig'] = $generationConfig;
        }

        $jsonPayload = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // Clean model name (strip leading 'models/' prefix if present)
        $cleanModel = preg_replace('#^models/#', '', trim($model));
        if (empty($cleanModel)) {
            $cleanModel = 'gemini-3.8-flash';
        }

        // Build list of models to try in sequence if 404 / deprecated occurs.
        // Active 2026 models are prioritized; legacy models automatically fall back to gemini-3.8-flash.
        $modelsToTry = [$cleanModel];

        if ($cleanModel === 'gemini-3.8-flash') {
            $modelsToTry = ['gemini-3.8-flash', 'gemini-3.5-flash', 'gemini-3.1-pro-preview'];
        } elseif ($cleanModel === 'gemini-3.1-pro-preview') {
            $modelsToTry = ['gemini-3.1-pro-preview', 'gemini-3.8-flash', 'gemini-3.5-flash'];
        } elseif ($cleanModel === 'gemini-3.5-flash') {
            $modelsToTry = ['gemini-3.5-flash', 'gemini-3.8-flash', 'gemini-3.1-pro-preview'];
        } elseif ($cleanModel === 'gemini-2.5-flash' || $cleanModel === 'gemini-2.5-flash-lite' || $cleanModel === 'gemini-2.0-flash' || $cleanModel === 'gemini-1.5-flash') {
            $modelsToTry = [$cleanModel, 'gemini-3.8-flash', 'gemini-3.5-flash', 'gemini-3.1-pro-preview'];
        } elseif ($cleanModel === 'gemini-2.5-pro' || $cleanModel === 'gemini-2.0-pro' || $cleanModel === 'gemini-1.5-pro') {
            $modelsToTry = [$cleanModel, 'gemini-3.1-pro-preview', 'gemini-3.8-flash', 'gemini-3.5-flash'];
        } else {
            $modelsToTry = [$cleanModel, 'gemini-3.8-flash', 'gemini-3.5-flash', 'gemini-3.1-pro-preview'];
        }

        // De-duplicate while preserving order
        $modelsToTry = array_values(array_unique($modelsToTry));

        $lastErrorMsg = '';
        $lastHttpCode = 0;

        foreach ($modelsToTry as $currentCandidate) {
            $candidateName = preg_replace('#^models/#', '', trim($currentCandidate));

            // Try v1beta first, then v1
            $apiVersions = ['v1beta', 'v1'];
            foreach ($apiVersions as $ver) {
                $url = "https://generativelanguage.googleapis.com/{$ver}/models/" . urlencode($candidateName) . ":generateContent?key=" . urlencode($apiKey);

                $curlRes = gemini_curl_request(
                    $url,
                    [
                        'Content-Type: application/json',
                        'x-goog-api-key: ' . $apiKey,
                        'User-Agent: Standalone-Qwiki-Gemini-Assistant/1.0'
                    ],
                    $jsonPayload,
                    45
                );
                $response = $curlRes['response'];
                $httpCode = $curlRes['httpCode'];
                $curlError = $curlRes['error'];

                if ($curlError) {
                    return ['success' => false, 'is_network_error' => true, 'error' => 'Connection to Gemini API failed: ' . $curlError];
                }

                $resData = json_decode($response, true);
                $lastHttpCode = $httpCode;

                // Success!
                if ($httpCode === 200 && empty($resData['error'])) {
                    $text = $resData['candidates'][0]['content']['parts'][0]['text'] ?? '';
                    return [
                        'success' => true,
                        'text' => $text,
                        'raw' => $resData,
                        'model_used' => $candidateName,
                        'api_version' => $ver
                    ];
                }

                // Fall back to next model/version on 404, deprecated model, or transient 429/5xx high-demand errors
                $rawErrMsg = $resData['error']['message'] ?? "Gemini API error (HTTP {$httpCode})";
                $status = $resData['error']['status'] ?? '';
                $shouldFallback = in_array($httpCode, [404, 429, 500, 502, 503, 504], true)
                    || $status === 'UNAVAILABLE'
                    || $status === 'RESOURCE_EXHAUSTED'
                    || stripos($rawErrMsg, 'no longer available') !== false
                    || stripos($rawErrMsg, 'high demand') !== false
                    || stripos($rawErrMsg, 'overloaded') !== false;
                if (!$shouldFallback) {
                    $errorMsg = $rawErrMsg;
                    if ($status === 'INVALID_ARGUMENT' && stripos($errorMsg, 'API key') !== false) {
                        $errorMsg = 'Invalid Gemini API key. Please check the key in AI Assistant Settings.';
                    }
                    return ['success' => false, 'error' => $errorMsg, 'http_code' => $httpCode];
                }

                // If 404, capture informative message and try next version/model
                $upstreamMsg = !empty($resData['error']['message']) ? (' (' . $resData['error']['message'] . ')') : '';
                $lastErrorMsg = "Model '{$candidateName}' was not found in API version {$ver}{$upstreamMsg}.";
            }
        }

        // If all candidate models returned 404, attempt discovery via ListModels to give user the exact active models
        $listRes = gemini_list_models($apiKey);
        if ($listRes['success'] && !empty($listRes['models'])) {
            $availNames = array_column($listRes['models'], 'id');
            $availPreview = array_slice($availNames, 0, 5);
            $lastErrorMsg = "Model '{$model}' is not available for your API key. Active models found: " . implode(', ', $availPreview) . ". Please select one in AI Assistant Settings.";
            return [
                'success' => false,
                'error' => $lastErrorMsg,
                'http_code' => 404,
                'available_models' => $listRes['models']
            ];
        }

        return ['success' => false, 'error' => $lastErrorMsg ?: "Model '{$model}' was not found or is unavailable.", 'http_code' => $lastHttpCode];
    }
}

// -------------------------------------------------------------
// Helper to retrieve document content by slug or file
// -------------------------------------------------------------
if (!function_exists('gemini_find_document')) {
    function gemini_find_document($slug, $baseDir, array $books) {
        $found = null;
        $searchRecursive = function($items) use (&$searchRecursive, $slug, &$found) {
            foreach ($items as $item) {
                if (($item['slug'] ?? '') === $slug) {
                    $found = $item;
                    return;
                }
                if (!empty($item['items'])) {
                    $searchRecursive($item['items']);
                    if ($found) return;
                }
            }
        };

        foreach ($books as $book) {
            if (!empty($book['items'])) {
                $searchRecursive($book['items']);
                if ($found) break;
            }
        }

        if (!$found) return null;

        $content = '';
        if (!empty($found['file'])) {
            $filePath = $baseDir . '/' . $found['file'];
            if (file_exists($filePath)) {
                $content = @file_get_contents($filePath) ?: '';
            }
        }

        return [
            'item' => $found,
            'title' => $found['title'] ?? ucfirst($slug),
            'content' => $content,
            'description' => $found['description'] ?? '',
            'image' => $found['image'] ?? '',
            'tags' => $found['tags'] ?? []
        ];
    }
}

// -------------------------------------------------------------
// 1. GET SETTINGS
// -------------------------------------------------------------
if ($action === 'ext_gemini_get_settings') {
    $cfg = gemini_get_resolved_config();
    gemini_json_reply([
        'success' => true,
        // Backward-compatible fields
        'hasKey' => $cfg['hasKey'],
        'maskedKey' => $cfg['maskedKey'],
        'isEnvKey' => $cfg['isEnvKey'],
        'model' => $cfg['model'],
        'isDemo' => $isDemo,

        // Hierarchical key metadata
        'keySource' => $cfg['keySource'], // 'user' | 'site' | 'env' | 'none'
        'username' => $cfg['username'],
        'hasUserKey' => $cfg['hasUserKey'],
        'maskedUserKey' => $cfg['maskedUserKey'],
        'userModel' => $cfg['userModel'],

        'hasSiteKey' => $cfg['hasSiteKey'],
        'maskedSiteKey' => $cfg['maskedSiteKey'],
        'siteModel' => $cfg['siteModel'],
        'isAdmin' => $cfg['isAdmin']
    ]);
    return;
}

// -------------------------------------------------------------
// 2. SAVE SETTINGS
// -------------------------------------------------------------
if ($action === 'ext_gemini_save_settings') {
    if ($isDemo) {
        gemini_json_reply(['success' => false, 'error' => 'Settings modifications are disabled in Demo Mode.'], 403);
        return;
    }

    $currentUser = Auth::getCurrentUser();
    $username = $currentUser['username'] ?? '';
    $isAdmin = Auth::isAdmin();

    // 1. Handle User Personal Key & Model (Allowed for any signed-in user)
    $hasUserKeyParam = array_key_exists('userApiKey', $params);
    $hasUserModelParam = array_key_exists('userModel', $params);
    $clearUserKey = !empty($params['clearUserKey']);
    $target = $params['target'] ?? '';

    if ($clearUserKey && !empty($username)) {
        Auth::updateUserGeminiSettings($username, '', '');
    } elseif ($hasUserKeyParam && !empty($username)) {
        $rawUserKey = trim($params['userApiKey']);
        $userModel = $hasUserModelParam ? trim($params['userModel']) : null;
        Auth::updateUserGeminiSettings($username, $rawUserKey, $userModel);
    } elseif ($target === 'user' && !empty($username) && isset($params['apiKey'])) {
        $rawUserKey = trim($params['apiKey']);
        $userModel = isset($params['model']) ? trim($params['model']) : null;
        Auth::updateUserGeminiSettings($username, $rawUserKey, $userModel);
    } elseif (!$isAdmin && !empty($username) && isset($params['apiKey'])) {
        // Non-admin sending legacy apiKey parameter: save as personal key override
        $rawUserKey = trim($params['apiKey']);
        $userModel = isset($params['model']) ? trim($params['model']) : null;
        Auth::updateUserGeminiSettings($username, $rawUserKey, $userModel);
    }

    // 2. Handle Site Default Key & Model (Admin only)
    $hasSiteKeyParam = array_key_exists('siteApiKey', $params);
    $hasSiteModelParam = array_key_exists('siteModel', $params);
    $hasLegacyKeyParam = array_key_exists('apiKey', $params) && $target !== 'user';
    $hasLegacyModelParam = array_key_exists('model', $params) && $target !== 'user';

    if ($hasSiteKeyParam || $hasSiteModelParam || ($isAdmin && ($hasLegacyKeyParam || $hasLegacyModelParam))) {
        if (!$isAdmin) {
            gemini_json_reply(['success' => false, 'error' => 'Administrator permission required to change site default settings.'], 403);
            return;
        }

        $config = Config::load();
        if (!isset($config['gemini']) || !is_array($config['gemini'])) {
            $config['gemini'] = [];
        }

        $rawSiteKey = $hasSiteKeyParam ? trim($params['siteApiKey']) : ($hasLegacyKeyParam ? trim($params['apiKey']) : null);
        $rawSiteModel = $hasSiteModelParam ? trim($params['siteModel']) : ($hasLegacyModelParam ? trim($params['model']) : null);

        if ($rawSiteKey !== null) {
            if ($rawSiteKey !== '' && strpos($rawSiteKey, '••••') === false) {
                $config['gemini']['apiKey'] = $rawSiteKey;
            } elseif ($rawSiteKey === '') {
                $config['gemini']['apiKey'] = '';
            }
        }

        if ($rawSiteModel !== null) {
            $config['gemini']['model'] = !empty($rawSiteModel) ? $rawSiteModel : 'gemini-3.8-flash';
        }

        Config::save($config);
    }

    $cfg = gemini_get_resolved_config();
    gemini_json_reply([
        'success' => true,
        // Backward-compatible fields
        'hasKey' => $cfg['hasKey'],
        'maskedKey' => $cfg['maskedKey'],
        'isEnvKey' => $cfg['isEnvKey'],
        'model' => $cfg['model'],
        'keySource' => $cfg['keySource'],

        // Hierarchical key metadata
        'username' => $cfg['username'],
        'hasUserKey' => $cfg['hasUserKey'],
        'maskedUserKey' => $cfg['maskedUserKey'],
        'userModel' => $cfg['userModel'],

        'hasSiteKey' => $cfg['hasSiteKey'],
        'maskedSiteKey' => $cfg['maskedSiteKey'],
        'siteModel' => $cfg['siteModel'],
        'isAdmin' => $cfg['isAdmin']
    ]);
    return;
}

// -------------------------------------------------------------
// 3. TEST CONNECTION
// -------------------------------------------------------------
if ($action === 'ext_gemini_test_connection') {
    $testKey = trim($params['apiKey'] ?? ($params['userApiKey'] ?? ($params['siteApiKey'] ?? '')));
    $cfg = gemini_get_resolved_config();
    
    // If not a new key, use configured key
    if (empty($testKey) || strpos($testKey, '••••') !== false) {
        $testKey = $cfg['apiKey'];
    }

    $testModel = trim($params['model'] ?? ($params['userModel'] ?? ($params['siteModel'] ?? $cfg['model'])));
    if (empty($testModel)) {
        $testModel = 'gemini-3.8-flash';
    }

    if (empty($testKey)) {
        if ($isDemo) {
            gemini_json_reply([
                'success' => true,
                'message' => 'Demo Mode: API key is simulated. Connected to ' . htmlspecialchars($testModel) . '.',
                'model' => $testModel,
                'available_models' => [
                    ['id' => 'gemini-2.5-flash', 'name' => 'Gemini 2.5 Flash', 'description' => 'Fast, hybrid reasoning (Demo)'],
                    ['id' => 'gemini-2.5-pro', 'name' => 'Gemini 2.5 Pro', 'description' => 'Deep reasoning & coding (Demo)']
                ]
            ]);
            return;
        }
        gemini_json_reply(['success' => false, 'error' => 'Please provide a Gemini API key to test.']);
        return;
    }

    $contents = [
        [
            'parts' => [
                ['text' => 'Respond with the exact word: OK']
            ]
        ]
    ];

    $res = gemini_call_api($testKey, $testModel, $contents, ['temperature' => 0.1]);

    if (!$res['success']) {
        $availableModels = [];
        if (empty($res['is_network_error'])) {
            $modelsList = gemini_list_models($testKey);
            $availableModels = $modelsList['success'] ? $modelsList['models'] : [];
        }
        gemini_json_reply([
            'success' => false,
            'error' => $res['error'],
            'available_models' => $availableModels
        ]);
        return;
    }

    // Discover models available on this key
    $modelsList = gemini_list_models($testKey);
    $availableModels = $modelsList['success'] ? $modelsList['models'] : [];

    $modelUsed = $res['model_used'] ?? $testModel;
    $msg = 'Successfully connected to Google Gemini (' . htmlspecialchars($modelUsed) . ')!';
    if ($modelUsed !== $testModel) {
        $msg = 'Connected to Google Gemini! Note: switched from unavailable \'' . htmlspecialchars($testModel) . '\' to active model \'' . htmlspecialchars($modelUsed) . '\'.';
    }

    gemini_json_reply([
        'success' => true,
        'message' => $msg,
        'model' => $modelUsed,
        'available_models' => $availableModels
    ]);
    return;
}

// -------------------------------------------------------------
// 3b. LIST AVAILABLE MODELS FOR KEY
// -------------------------------------------------------------
if ($action === 'ext_gemini_list_models') {
    if ($isDemo) {
        gemini_json_reply([
            'success' => true,
            'models' => [
                ['id' => 'gemini-2.5-flash', 'name' => 'Gemini 2.5 Flash', 'description' => 'Fast, hybrid reasoning (Demo)'],
                ['id' => 'gemini-2.5-pro', 'name' => 'Gemini 2.5 Pro', 'description' => 'Deep reasoning & coding (Demo)'],
                ['id' => 'gemini-2.5-flash-lite', 'name' => 'Gemini 2.5 Flash-Lite', 'description' => 'Cost-effective high throughput (Demo)'],
                ['id' => 'gemini-3.5-flash', 'name' => 'Gemini 3.5 Flash', 'description' => 'Next-gen high performance (Demo)']
            ]
        ]);
        return;
    }

    $testKey = trim($params['apiKey'] ?? ($params['userApiKey'] ?? ($params['siteApiKey'] ?? '')));
    $cfg = gemini_get_resolved_config();
    if (empty($testKey) || strpos($testKey, '••••') !== false) {
        $testKey = $cfg['apiKey'];
    }

    if (empty($testKey)) {
        gemini_json_reply(['success' => false, 'error' => 'API key is required to list available models.']);
        return;
    }

    $res = gemini_list_models($testKey);
    gemini_json_reply($res);
    return;
}

// -------------------------------------------------------------
// 4. GENERATE SOCIAL & METADATA (OG Title, Desc, Tags, Blurb)
// -------------------------------------------------------------
if ($action === 'ext_gemini_generate_meta') {
    $slug = trim($params['slug'] ?? '');
    $docTitle = trim($params['title'] ?? '');
    $content = trim($params['content'] ?? '');

    $config = Config::load();
    if (!empty($slug)) {
        if (!Auth::isAdmin() && Navigation::isNodeAdminOnly($config['books'] ?? [], $slug)) {
            gemini_json_reply(['success' => false, 'error' => 'Unauthorized'], 403);
            return;
        }
        $doc = gemini_find_document($slug, $baseDir, $config['books'] ?? []);
        if ($doc) {
            if (!Navigation::isChapterVisibleForStatus($doc['item'], Auth::isAdmin(), Auth::canViewDrafts(), Auth::canViewArchived())) {
                gemini_json_reply(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }
            if (empty($content)) {
                $docTitle = !empty($docTitle) ? $docTitle : $doc['title'];
                $content = $doc['content'];
            }
        }
    }

    if (empty($content) && empty($docTitle)) {
        gemini_json_reply(['success' => false, 'error' => 'Document title or content is required to generate metadata.']);
        return;
    }

    $cfg = gemini_get_resolved_config();

    // Fallback in demo mode to simulated metadata
    if ($isDemo) {
        $cleanSnippet = preg_replace('/[#*_>`~=-]/', '', strip_tags($content));
        $cleanSnippet = trim(preg_replace('/\s+/', ' ', $cleanSnippet));
        $mockDesc = (mb_strlen($cleanSnippet) > 150) ? mb_substr($cleanSnippet, 0, 147) . '...' : ($cleanSnippet ?: 'Documentation guide for ' . $docTitle);
        gemini_json_reply([
            'success' => true,
            'isMock' => true,
            'metadata' => [
                'description' => $mockDesc,
                'tags' => ['Guide', 'Documentation', 'Reference', 'Qwiki'],
                'social_blurb' => "🚀 Explore the documentation for '{$docTitle}'!\n\nKey takeaways inside.\n\n#Documentation #DevTools #Guide",
                'headline_suggestions' => [
                    "Mastering {$docTitle}: Complete Overview",
                    "Everything You Need to Know About {$docTitle}"
                ]
            ]
        ]);
        return;
    }

    if (empty($cfg['apiKey'])) {
        gemini_json_reply(['success' => false, 'error' => 'Gemini API key is not configured. Go to the Settings tab in AI Assistant to configure your key.']);
        return;
    }

    // Truncate input content to ~20,000 characters to keep prompt fast and token-efficient
    if (mb_strlen($content) > 20000) {
        $content = mb_substr($content, 0, 20000) . "\n...[truncated]";
    }

    $prompt = "You are an expert technical documentation editor and social media strategist.\n";
    $prompt .= "Analyze the following documentation page and generate high-impact social media & SEO metadata.\n\n";
    $prompt .= "Document Title: {$docTitle}\n";
    $prompt .= "Document Content:\n{$content}\n\n";
    $prompt .= "Requirements:\n";
    $prompt .= "1. 'description': Crisp, engaging summary strictly under 160 characters (ideal for OpenGraph and Twitter cards). Do not cut off mid-sentence.\n";
    $prompt .= "2. 'tags': 3 to 6 highly relevant topic/technology keyword tags.\n";
    $prompt .= "3. 'social_blurb': A ready-to-share social post (for X/Twitter or LinkedIn) featuring a hook, 2-3 bullet highlights, and 2-3 relevant hashtags.\n";
    $prompt .= "4. 'headline_suggestions': 2 alternative catchy but professional titles.\n";

    $contents = [
        ['parts' => [['text' => $prompt]]]
    ];

    $generationConfig = [
        'temperature' => 0.7,
        'responseMimeType' => 'application/json',
        'responseSchema' => [
            'type' => 'OBJECT',
            'properties' => [
                'description' => ['type' => 'STRING'],
                'tags' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'social_blurb' => ['type' => 'STRING'],
                'headline_suggestions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']]
            ],
            'required' => ['description', 'tags', 'social_blurb']
        ]
    ];

    $res = gemini_call_api($cfg['apiKey'], $cfg['model'], $contents, $generationConfig);
    if (!$res['success']) {
        gemini_json_reply(['success' => false, 'error' => $res['error']]);
        return;
    }

    $parsed = json_decode($res['text'], true);
    if (!is_array($parsed)) {
        // Fallback regex attempt if raw JSON was wrapped
        if (preg_match('/\{[\s\S]*\}/', $res['text'], $m)) {
            $parsed = json_decode($m[0], true);
        }
    }

    if (!is_array($parsed) || empty($parsed['description'])) {
        gemini_json_reply(['success' => false, 'error' => 'Failed to parse structured metadata from Gemini response.', 'raw' => $res['text']]);
        return;
    }

    gemini_json_reply([
        'success' => true,
        'metadata' => [
            'description' => trim($parsed['description']),
            'tags' => array_values(array_filter(array_map('trim', $parsed['tags'] ?? []))),
            'social_blurb' => trim($parsed['social_blurb'] ?? ''),
            'headline_suggestions' => array_values(array_filter(array_map('trim', $parsed['headline_suggestions'] ?? [])))
        ]
    ]);
    return;
}

// -------------------------------------------------------------
// 5. GENERATE EXECUTIVE TL;DR / DOCUMENT SUMMARY
// -------------------------------------------------------------
if ($action === 'ext_gemini_summarize') {
    $slug = trim($params['slug'] ?? '');
    $docTitle = trim($params['title'] ?? '');
    $content = trim($params['content'] ?? '');

    $config = Config::load();
    if (!empty($slug)) {
        if (!Auth::isAdmin() && Navigation::isNodeAdminOnly($config['books'] ?? [], $slug)) {
            gemini_json_reply(['success' => false, 'error' => 'Unauthorized'], 403);
            return;
        }
        $doc = gemini_find_document($slug, $baseDir, $config['books'] ?? []);
        if ($doc) {
            if (!Navigation::isChapterVisibleForStatus($doc['item'], Auth::isAdmin(), Auth::canViewDrafts(), Auth::canViewArchived())) {
                gemini_json_reply(['success' => false, 'error' => 'Unauthorized'], 403);
                return;
            }
            if (empty($content)) {
                $docTitle = !empty($docTitle) ? $docTitle : $doc['title'];
                $content = $doc['content'];
            }
        }
    }

    if (empty($content)) {
        gemini_json_reply(['success' => false, 'error' => 'Document content is empty or could not be found.']);
        return;
    }

    $cfg = gemini_get_resolved_config();

    if ($isDemo) {
        $tldr = "> **TL;DR:** This document explains the essential features, architecture, and workflows of {$docTitle}. Designed for quick onboarding and practical reference.\n";
        gemini_json_reply([
            'success' => true,
            'isMock' => true,
            'tldr' => $tldr
        ]);
        return;
    }

    if (empty($cfg['apiKey'])) {
        gemini_json_reply(['success' => false, 'error' => 'Gemini API key is not configured.']);
        return;
    }

    if (mb_strlen($content) > 20000) {
        $content = mb_substr($content, 0, 20000) . "\n...[truncated]";
    }

    $prompt = "You are an expert documentation technical writer.\n";
    $prompt .= "Read the following document and generate an Executive TL;DR summary callout block formatted in clean GitHub-style Markdown.\n";
    $prompt .= "Format:\n> **TL;DR:** [2-3 concise sentences summarizing the core purpose, what readers will learn, and key prerequisites or outcomes].\n\n";
    $prompt .= "Title: {$docTitle}\n";
    $prompt .= "Content:\n{$content}\n";

    $contents = [
        ['parts' => [['text' => $prompt]]]
    ];

    $res = gemini_call_api($cfg['apiKey'], $cfg['model'], $contents, ['temperature' => 0.4]);
    if (!$res['success']) {
        gemini_json_reply(['success' => false, 'error' => $res['error']]);
        return;
    }

    gemini_json_reply([
        'success' => true,
        'tldr' => trim($res['text'])
    ]);
    return;
}

// -------------------------------------------------------------
// 6. APPLY METADATA DIRECTLY TO DOCUMENT IN QWIKI.JSON
// -------------------------------------------------------------
if ($action === 'ext_gemini_apply_meta') {
    if (!Auth::canEditContent()) {
        gemini_json_reply(['success' => false, 'error' => 'Administrator or content editor privileges are required to apply metadata changes directly to document definitions.'], 403);
        return;
    }
    if ($isDemo) {
        gemini_json_reply(['success' => false, 'error' => 'Modifying documents is restricted in Demo Mode.'], 403);
        return;
    }

    $slug = trim($params['slug'] ?? '');
    $description = trim($params['description'] ?? '');
    $rawTags = $params['tags'] ?? [];

    if (empty($slug)) {
        gemini_json_reply(['success' => false, 'error' => 'Document slug is required.']);
        return;
    }

    $tags = [];
    if (is_array($rawTags)) {
        $tags = array_values(array_filter(array_map('trim', $rawTags)));
    } elseif (is_string($rawTags)) {
        $tags = array_values(array_filter(array_map('trim', explode(',', $rawTags))));
    }

    $config = Config::load();
    if (!Auth::isAdmin() && Navigation::isNodeAdminOnly($config['books'] ?? [], $slug)) {
        gemini_json_reply(['success' => false, 'error' => 'Unauthorized'], 403);
        return;
    }
    $targetChapter = Navigation::findChapterBySlug($config['books'] ?? [], $slug);
    if ($targetChapter && !Navigation::isChapterVisibleForStatus($targetChapter, Auth::isAdmin(), Auth::canViewDrafts(), Auth::canViewArchived())) {
        gemini_json_reply(['success' => false, 'error' => 'Unauthorized'], 403);
        return;
    }
    if (Config::isChapterProtected($slug, $config['books'] ?? []) || Config::isChapterAncestorProtected($slug, $config['books'] ?? [])) {
        gemini_json_reply(['success' => false, 'error' => 'This document is protected and cannot be modified.'], 403);
        return;
    }

    $found = false;

    $updateRecursive = function(&$items) use (&$updateRecursive, $slug, $description, $tags, &$found) {
        foreach ($items as &$item) {
            if (($item['slug'] ?? '') === $slug) {
                $item['description'] = $description;
                if (!empty($tags)) {
                    $item['tags'] = $tags;
                }
                $found = true;
                return;
            }
            if (!empty($item['items'])) {
                $updateRecursive($item['items']);
                if ($found) return;
            }
        }
    };

    if (!empty($config['books'])) {
        $updateRecursive($config['books']);
    }

    if (!$found) {
        gemini_json_reply(['success' => false, 'error' => "Document with slug '{$slug}' not found."]);
        return;
    }

    Config::save($config);
    gemini_json_reply([
        'success' => true,
        'message' => 'Metadata successfully applied and saved to document!',
        'slug' => $slug,
        'description' => $description,
        'tags' => $tags
    ]);
    return;
}

gemini_json_reply(['success' => false, 'error' => "Unknown action '{$action}'."], 400);
