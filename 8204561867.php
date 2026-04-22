<?php
/**
 * Конфигурационный файл
 * ОБЯЗАТЕЛЬНО НАСТРОЙТЕ ПЕРЕД ИСПОЛЬЗОВАНИЕМ!
 */

// ====== TELEGRAM BOT НАСТРОЙКИ ======
// Получите токен бота у @BotFather в Telegram
define('TELEGRAM_BOT_TOKEN', '8724686349:AAFtULgpqHHw4pyscQrmK0QDsrC3tfgxyIM');

// Ваш Telegram ID для получения уведомлений
// Узнать свой ID можно у бота @userinfobot
define('TELEGRAM_CHAT_ID', '8533487273');

// Включить/выключить отправку в Telegram
define('TELEGRAM_ENABLED', true);

// ====== НАСТРОЙКИ ЛОГИРОВАНИЯ ======
// Файлы для хранения логов
define('LOG_FILE_JSON', 'logs.json');
define('LOG_FILE_TXT', 'logs.txt');

// Максимальное количество логов в файле (0 = без ограничений)
define('MAX_LOGS', 1000);

// ====== ДОПОЛНИТЕЛЬНЫЕ НАСТРОЙКИ ======
// Временная зона
date_default_timezone_set('Europe/Moscow');

// Отправлять ли скриншот карты в Telegram
define('SEND_MAP_IMAGE', true);

// Минимальное время между уведомлениями от одного IP (в секундах)
define('RATE_LIMIT_SECONDS', 60); // 5 минут

?>


