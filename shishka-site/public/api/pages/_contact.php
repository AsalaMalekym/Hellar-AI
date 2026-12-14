<?php
declare(strict_types=1);
if (!defined('SHISHKA_PAGE')) { http_response_code(404); exit; }

// Both guest templates use this single, public contact number.
$venuePhone = '+7 (900) 903-26-98';
$venueDial = 'tel:+'.preg_replace('/[^0-9]/', '', $venuePhone);
