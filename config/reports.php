<?php

return [
    'daily_companies' => array_values(array_filter(array_map('trim', explode(',', (string) env('DAILY_REPORT_COMPANIES', ''))), fn ($id) => ctype_digit($id) && (int) $id > 0)),
];
