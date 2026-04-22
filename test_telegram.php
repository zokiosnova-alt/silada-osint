<?php
/**
 * Быстрый тест Telegram бота
 * Откройте этот файл в браузере для проверки
 */

require_once 'config.php';

echo "<h1>🤖 Тест Telegram Бота</h1>";
echo "<hr>";

// Проверка настроек
echo "<h2>📋 Настройки:</h2>";
echo "Bot Token: " . substr(TELEGRAM_BOT_TOKEN, 0, 20) . "...<br>";
echo "Chat ID: " . TELEGRAM_CHAT_ID . "<br>";
echo "Telegram Enabled: " . (TELEGRAM_ENABLED ? 'ДА ✅' : 'НЕТ ❌') . "<br>";
echo "<hr>";

// Отправка тестового сообщения
echo "<h2>📤 Отправка тестового сообщения...</h2>";

$url = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/sendMessage";

$testMessage = "🎉 <b>ТЕСТ УСПЕШЕН!</b>\n\n";
$testMessage .= "✅ Telegram бот настроен правильно!\n";
$testMessage .= "✅ Сообщения доставляются!\n\n";
$testMessage .= "🚀 <b>IP Logger готов к работе!</b>\n\n";
$testMessage .= "⏰ Время: " . date('Y-m-d H:i:s');

$data = [
    'chat_id' => TELEGRAM_CHAT_ID,
    'text' => $testMessage,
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
$response = json_decode($result, true);

if ($response && isset($response['ok']) && $response['ok']) {
    echo "<div style='background: #d4edda; color: #155724; padding: 20px; border-radius: 10px; border-left: 5px solid #28a745;'>";
    echo "<h3>✅ УСПЕХ!</h3>";
    echo "<p>Сообщение успешно отправлено в Telegram!</p>";
    echo "<p>Проверьте ваш Telegram - вы должны получить тестовое сообщение.</p>";
    echo "</div>";
} else {
    echo "<div style='background: #f8d7da; color: #721c24; padding: 20px; border-radius: 10px; border-left: 5px solid #dc3545;'>";
    echo "<h3>❌ ОШИБКА!</h3>";
    echo "<p>Не удалось отправить сообщение в Telegram.</p>";
    echo "<p><strong>Возможные причины:</strong></p>";
    echo "<ul>";
    echo "<li>Неверный Bot Token</li>";
    echo "<li>Неверный Chat ID</li>";
    echo "<li>Бот не запущен (нажмите /start в боте)</li>";
    echo "<li>Проблемы с интернет-соединением</li>";
    echo "</ul>";
    echo "</div>";
}

echo "<hr>";
echo "<h2>📊 Детальный ответ API:</h2>";
echo "<pre style='background: #f4f4f4; padding: 15px; border-radius: 5px; overflow-x: auto;'>";
print_r($response);
echo "</pre>";

echo "<hr>";
echo "<p><a href='index.html' style='background: #667eea; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>← Вернуться на главную</a></p>";
?>

