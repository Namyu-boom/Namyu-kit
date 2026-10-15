<?php
declare(strict_types=1);
require '/var/www/app/bootstrap.php';
namyu_migrate();
echo json_encode(['home'=>namyu_page_document('home'),'common'=>namyu_page_document('common-header')],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
