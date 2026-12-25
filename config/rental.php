<?php

return [
    'grace_days' => 7,
    'plans' => [
        'pilot' => ['branches' => 3, 'assets' => 100, 'memberships' => 10],
        'pro' => ['branches' => 20, 'assets' => 2000, 'memberships' => 100],
    ],
    'legacy_admins' => array_filter(explode(',', env('RENTIFY_LEGACY_ADMINS', ''))),
    'tax_bps' => (int) env('RENTIFY_TAX_BPS', 0),
    'insurance' => (int) env('RENTIFY_INSURANCE', 0),
];
