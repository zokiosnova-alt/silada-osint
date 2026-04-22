<?php
/**
 * Расширенный Logger с интеграцией Telegram
 * Собирает детальную информацию о посетителях и отправляет в Telegram
 */

require_once 'config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Обработка preflight запросов
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Обработка GET запросов (для теста)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'success' => true,
        'message' => 'Logger работает! Используйте POST для отправки данных',
        'telegram_configured' => TELEGRAM_ENABLED && TELEGRAM_BOT_TOKEN !== 'YOUR_BOT_TOKEN_HERE'
    ]);
    exit();
}

// ==================== ФУНКЦИИ ПОЛУЧЕНИЯ IP ====================

function getRealIP() {
    $ipHeaders = [
        'HTTP_CF_CONNECTING_IP',     // Cloudflare
        'HTTP_X_REAL_IP',             // Nginx proxy
        'HTTP_X_FORWARDED_FOR',       // Стандартный заголовок прокси
        'HTTP_X_FORWARDED',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
        'HTTP_CLIENT_IP',
        'REMOTE_ADDR'
    ];
    
    foreach ($ipHeaders as $header) {
        if (!empty($_SERVER[$header])) {
            $ip = $_SERVER[$header];
            
            if (strpos($ip, ',') !== false) {
                $ips = explode(',', $ip);
                $ip = trim($ips[0]);
            }
            
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }
    
    return $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
}

function getAllIPHeaders() {
    return [
        'REMOTE_ADDR' => $_SERVER['REMOTE_ADDR'] ?? null,
        'HTTP_X_FORWARDED_FOR' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
        'HTTP_CF_CONNECTING_IP' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
        'HTTP_X_REAL_IP' => $_SERVER['HTTP_X_REAL_IP'] ?? null,
        'HTTP_CLIENT_IP' => $_SERVER['HTTP_CLIENT_IP'] ?? null,
        'HTTP_FORWARDED' => $_SERVER['HTTP_FORWARDED'] ?? null,
    ];
}

// ==================== ПРОВЕРКА RATE LIMIT ====================

function checkRateLimit($ip) {
    $rateLimitFile = 'rate_limit.json';
    $rateLimits = [];
    
    if (file_exists($rateLimitFile)) {
        $rateLimits = json_decode(file_get_contents($rateLimitFile), true) ?: [];
    }
    
    $now = time();
    
    // Очистка старых записей
    foreach ($rateLimits as $key => $timestamp) {
        if ($now - $timestamp > RATE_LIMIT_SECONDS) {
            unset($rateLimits[$key]);
        }
    }
    
    // Проверка rate limit
    if (isset($rateLimits[$ip]) && ($now - $rateLimits[$ip]) < RATE_LIMIT_SECONDS) {
        return false; // Слишком частые запросы
    }
    
    // Сохраняем время последнего запроса
    $rateLimits[$ip] = $now;
    file_put_contents($rateLimitFile, json_encode($rateLimits));
    
    return true;
}

// ==================== TELEGRAM ФУНКЦИИ ====================

function sendTelegramMessage($message, $parseMode = 'HTML') {
    if (!TELEGRAM_ENABLED || TELEGRAM_BOT_TOKEN === 'YOUR_BOT_TOKEN_HERE') {
        return ['ok' => false, 'description' => 'Telegram не настроен'];
    }
    
    $url = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/sendMessage";
    
    $data = [
        'chat_id' => TELEGRAM_CHAT_ID,
        'text' => $message,
        'parse_mode' => $parseMode,
        'disable_web_page_preview' => false
    ];
    
    $options = [
        'http' => [
            'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
            'method'  => 'POST',
            'content' => http_build_query($data),
            'timeout' => 10
        ]
    ];
    
    $context = stream_context_create($options);
    $result = @file_get_contents($url, false, $context);
    
    return json_decode($result, true);
}

function sendTelegramPhoto($photoUrl, $caption = '') {
    if (!TELEGRAM_ENABLED || TELEGRAM_BOT_TOKEN === 'YOUR_BOT_TOKEN_HERE') {
        return ['ok' => false];
    }
    
    $url = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/sendPhoto";
    
    $data = [
        'chat_id' => TELEGRAM_CHAT_ID,
        'photo' => $photoUrl,
        'caption' => $caption,
        'parse_mode' => 'HTML'
    ];
    
    $options = [
        'http' => [
            'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
            'method'  => 'POST',
            'content' => http_build_query($data),
            'timeout' => 10
        ]
    ];
    
    $context = stream_context_create($options);
    $result = @file_get_contents($url, false, $context);
    
    return json_decode($result, true);
}

function formatTelegramMessage($data) {
    $realIP = $data['server_data']['real_ip'] ?? 'Unknown';
    $geoData = $data['client_data']['geoData'] ?? null;
    $browserAnalysis = $data['client_data']['browserAnalysis'] ?? [];
    
    // Эмодзи для статусов
    $botStatus = ($data['client_data']['automation']['isBot'] ?? false) ? '🤖 БОТ' : '✅ Человек';
    $mobileStatus = ($browserAnalysis['mobile'] ?? false) ? '📱' : '💻';
    
    // Формируем красивое сообщение
    $message = "🎯 <b>НОВЫЙ ВИЗИТ!</b>\n";
    $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
    
    // IP и геолокация
    $message .= "🌐 <b>IP АДРЕС:</b> <code>{$realIP}</code>\n";
    
    if ($geoData) {
        $country = $geoData['country'] ?? 'Unknown';
        $city = $geoData['city'] ?? 'Unknown';
        $region = $geoData['region'] ?? '';
        $countryCode = $geoData['country_code'] ?? '';
        
        $message .= "🗺 <b>Локация:</b> {$country} {$countryCode}, {$city}" . ($region ? " ({$region})" : "") . "\n";
        $message .= "📮 <b>Почтовый код:</b> " . ($geoData['postal'] ?? 'N/A') . "\n";
        $message .= "🌐 <b>Провайдер:</b> " . ($geoData['org'] ?? 'Unknown') . "\n";
        $message .= "📡 <b>ASN:</b> " . ($geoData['asn'] ?? 'N/A') . "\n";
        
        if (!empty($geoData['latitude']) && !empty($geoData['longitude'])) {
            $lat = $geoData['latitude'];
            $lon = $geoData['longitude'];
            $message .= "📍 <b>Координаты:</b> <a href='https://www.google.com/maps?q={$lat},{$lon}'>{$lat}, {$lon}</a>\n";
        }
    }
    
    $message .= "\n";
    
    // Устройство и браузер
    $browser = $browserAnalysis['name'] ?? 'Unknown';
    $browserVer = $browserAnalysis['version'] ?? '';
    $os = $browserAnalysis['os'] ?? 'Unknown';
    
    $message .= "{$mobileStatus} <b>Устройство:</b>\n";
    $message .= "  🌐 <b>Браузер:</b> {$browser} {$browserVer}\n";
    $message .= "  🖥 <b>ОС:</b> {$os}\n";
    $message .= "  📐 <b>Разрешение:</b> " . ($data['client_data']['screen']['width'] ?? '?') . "x" . ($data['client_data']['screen']['height'] ?? '?') . "\n";
    
    // CPU и память
    $cpu = $data['client_data']['hardware']['hardwareConcurrency'] ?? 'Unknown';
    $ram = $data['client_data']['hardware']['deviceMemory'] ?? 'Unknown';
    $message .= "  🧠 <b>CPU ядер:</b> {$cpu}\n";
    $message .= "  💾 <b>RAM:</b> {$ram} GB\n";
    
    $message .= "\n";
    
    // Сетевые данные
    $message .= "📡 <b>Сеть:</b>\n";
    
    $connection = $data['client_data']['connection'] ?? null;
    if ($connection && is_array($connection)) {
        $connType = $connection['effectiveType'] ?? 'Unknown';
        $message .= "  🔗 <b>Тип:</b> {$connType}\n";
        
        if (isset($connection['downlink'])) {
            $message .= "  ⚡ <b>Скорость:</b> {$connection['downlink']} Mbps\n";
        }
    }
    
    // Локальные IP
    $localIPs = $data['client_data']['localIPs'] ?? [];
    if (!empty($localIPs) && is_array($localIPs) && $localIPs[0] !== 'unavailable') {
        $message .= "  🏠 <b>Локальный IP:</b> " . implode(', ', array_slice($localIPs, 0, 3)) . "\n";
    }
    
    // IPv6
    $ipv6 = $data['client_data']['ipv6'] ?? 'unavailable';
    if ($ipv6 !== 'unavailable') {
        $message .= "  🌐 <b>IPv6:</b> " . substr($ipv6, 0, 30) . "...\n";
    }
    
    $message .= "\n";
    
    // Fingerprints
    $message .= "🔐 <b>Fingerprint:</b>\n";
    
    $fingerprints = $data['client_data']['fingerprints'] ?? [];
    if (isset($fingerprints['canvas']['hash'])) {
        $message .= "  🎨 <b>Canvas:</b> <code>" . substr($fingerprints['canvas']['hash'], 0, 12) . "</code>\n";
    }
    if (isset($fingerprints['audio']['hash'])) {
        $message .= "  🎵 <b>Audio:</b> <code>" . substr($fingerprints['audio']['hash'], 0, 12) . "</code>\n";
    }
    
    $webgl = $fingerprints['webgl'] ?? [];
    if (!empty($webgl['renderer'])) {
        $renderer = substr($webgl['renderer'], 0, 30);
        $message .= "  🎮 <b>GPU:</b> {$renderer}\n";
    }
    
    if (isset($fingerprints['fonts']) && is_array($fingerprints['fonts'])) {
        $fontsCount = count($fingerprints['fonts']);
        $message .= "  ✍️ <b>Шрифтов:</b> {$fontsCount}\n";
    }
    
    $message .= "\n";
    
    // Дополнительная информация
    $message .= "ℹ️ <b>Дополнительно:</b>\n";
    $message .= "  🤖 <b>Статус:</b> {$botStatus}\n";
    
    $language = $data['client_data']['language'] ?? 'Unknown';
    $message .= "  🌍 <b>Язык:</b> {$language}\n";
    
    $timezone = $data['client_data']['time']['timezone'] ?? 'Unknown';
    $message .= "  🕐 <b>Часовой пояс:</b> {$timezone}\n";
    
    $battery = $data['client_data']['battery'] ?? null;
    if ($battery && is_array($battery)) {
        $batteryLevel = $battery['level'] ?? 'N/A';
        $charging = $battery['charging'] ?? false;
        $chargeIcon = $charging ? '🔌' : '🔋';
        $message .= "  {$chargeIcon} <b>Батарея:</b> {$batteryLevel}" . ($charging ? ' (заряжается)' : '') . "\n";
    }
    
    // Медиа устройства
    $mediaDevices = $data['client_data']['mediaDevices'] ?? null;
    if ($mediaDevices && is_array($mediaDevices)) {
        $cameras = $mediaDevices['videoinput'] ?? 0;
        $mics = $mediaDevices['audioinput'] ?? 0;
        $message .= "  📹 <b>Камер:</b> {$cameras} | 🎤 <b>Микрофонов:</b> {$mics}\n";
    }
    
    $message .= "\n";
    
    // Расширенные данные
    $extended = $data['client_data']['extended'] ?? null;
    if ($extended) {
        $message .= "📊 <b>Дополнительно:</b>\n";
        
        if (isset($extended['performance']['memory'])) {
            $memory = $extended['performance']['memory'];
            if (is_array($memory)) {
                $message .= "  💾 <b>Память JS:</b> " . ($memory['usedJSHeapSize'] ?? 'N/A') . "\n";
            }
        }
        
        if (isset($extended['performance']['timing'])) {
            $timing = $extended['performance']['timing'];
            if (is_array($timing)) {
                $loadTime = ($timing['loadTime'] ?? 0) . ' ms';
                $message .= "  ⚡ <b>Загрузка:</b> {$loadTime}\n";
            }
        }
        
        $message .= "\n";
    }
    
    $message .= "⏰ <b>Время:</b> " . date('Y-m-d H:i:s') . "\n";
    $message .= "━━━━━━━━━━━━━━━━━━━━\n";
    
    // Referrer
    $referrer = $data['client_data']['navigation']['referrer'] ?? 'Direct';
    if ($referrer !== 'Direct') {
        $message .= "🔗 <b>Откуда:</b> {$referrer}\n";
    }
    
    return $message;
}

// ==================== СОХРАНЕНИЕ ЛОГОВ ====================

function saveToLogs($logEntry) {
    // JSON лог
    $existingLogs = [];
    if (file_exists(LOG_FILE_JSON)) {
        $existingLogs = json_decode(file_get_contents(LOG_FILE_JSON), true) ?: [];
    }
    
    // Ограничение количества логов
    if (MAX_LOGS > 0 && count($existingLogs) >= MAX_LOGS) {
        $existingLogs = array_slice($existingLogs, -MAX_LOGS + 1);
    }
    
    $existingLogs[] = $logEntry;
    file_put_contents(LOG_FILE_JSON, json_encode($existingLogs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    
    // Текстовый лог (компактный формат)
    $ip = $logEntry['server_data']['real_ip'] ?? 'Unknown';
    $geoData = $logEntry['client_data']['geoData'] ?? null;
    $country = $geoData['country'] ?? 'Unknown';
    $city = $geoData['city'] ?? 'Unknown';
    $browser = $logEntry['client_data']['browserAnalysis']['name'] ?? 'Unknown';
    $os = $logEntry['client_data']['browserAnalysis']['os'] ?? 'Unknown';
    
    $txtLog = sprintf(
        "[%s] IP: %s | Location: %s, %s | Browser: %s | OS: %s\n",
        date('Y-m-d H:i:s'),
        $ip,
        $country,
        $city,
        $browser,
        $os
    );
    
    file_put_contents(LOG_FILE_TXT, $txtLog, FILE_APPEND);
}

// ==================== ГЛАВНАЯ ЛОГИКА ====================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawData = file_get_contents('php://input');
    $clientData = json_decode($rawData, true);
    
    if ($clientData) {
        $realIP = getRealIP();
        
        // Создаем лог entry
        $logEntry = [
            'id' => uniqid('log_', true),
            'timestamp' => date('Y-m-d H:i:s'),
            'client_data' => $clientData,
            'server_data' => [
                'real_ip' => $realIP,
                'all_ip_headers' => getAllIPHeaders(),
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
                'referer' => $_SERVER['HTTP_REFERER'] ?? null,
                'request_method' => $_SERVER['REQUEST_METHOD'] ?? null,
                'request_uri' => $_SERVER['REQUEST_URI'] ?? null,
                'server_time' => date('Y-m-d H:i:s'),
                'accept_language' => $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null,
                'accept_encoding' => $_SERVER['HTTP_ACCEPT_ENCODING'] ?? null,
                'host' => $_SERVER['HTTP_HOST'] ?? null,
                'connection' => $_SERVER['HTTP_CONNECTION'] ?? null,
            ]
        ];
        
        // Сохраняем в файлы
        saveToLogs($logEntry);
        
        // Отправляем в Telegram (с учетом rate limit)
        $telegramSent = false;
        if (TELEGRAM_ENABLED && checkRateLimit($realIP)) {
            $message = formatTelegramMessage($logEntry);
            $result = sendTelegramMessage($message);
            
            if ($result && isset($result['ok']) && $result['ok']) {
                $telegramSent = true;
                
                // Отправляем карту, если есть координаты
                if (SEND_MAP_IMAGE && isset($clientData['geoData']['latitude']) && isset($clientData['geoData']['longitude'])) {
                    $lat = $clientData['geoData']['latitude'];
                    $lon = $clientData['geoData']['longitude'];
                    
                    // Используем бесплатный API для статической карты
                    $mapUrl = "https://www.mapquestapi.com/staticmap/v5/map?key=KEY&center={$lat},{$lon}&zoom=13&size=600,400&type=map&locations={$lat},{$lon}";
                    
                    // Или используем OpenStreetMap
                    $mapUrl = "https://staticmap.openstreetmap.de/staticmap.php?center={$lat},{$lon}&zoom=13&size=600x400&markers={$lat},{$lon},red-pushpin";
                    
                    @sendTelegramPhoto($mapUrl, "📍 Местоположение посетителя");
                }
            }
        }
        
        // Отправляем ответ клиенту
        echo json_encode([
            'success' => true,
            'message' => 'Данные сохранены',
            'log_id' => $logEntry['id'],
            'telegram_sent' => $telegramSent
        ]);
    } else {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Неверный формат данных'
        ]);
    }
} else {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Метод не разрешен'
    ]);
}
?>
