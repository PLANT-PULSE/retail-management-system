<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Atlantic/Reykjavik');

const APP_NAME = 'Market MVP';
const BASE_URL = '/market';
const DB_HOST = '127.0.0.1';
const DB_NAME = 'market_mvp';
const DB_USER = 'root';
const DB_PASS = '';
const CURRENCY_SYMBOL = 'GHS ';
const LOW_STOCK_DEFAULT = 5;
const UPLOAD_DIR = __DIR__ . '/../uploads';
