<?php
// Demo data shared by the dashboard, the partner app and the API.
// Plan prices live HERE on the server, so the browser can never change what something costs.
const PARTNERS = [
  'spotify' => ['name' => 'Spotify', 'color' => '#16a34a', 'glyph' => 'note', 'category' => 'Subscription', 'tag' => 'Music streaming',
    'plans' => [
      'student'    => ['Premium Student',    89,  'Discounted plan for students'],
      'individual' => ['Premium Individual', 149, 'Ad-free music for 1 account'],
      'duo'        => ['Premium Duo',        199, 'Ad-free music for 2 accounts'],
      'family'     => ['Premium Family',     249, 'Up to 6 accounts'],
    ]],
  'netflix' => ['name' => 'Netflix', 'color' => '#dc2626', 'glyph' => 'n', 'category' => 'Subscription', 'tag' => 'Movies & series',
    'plans' => [
      'mobile'   => ['Mobile',   149, 'Phone and tablet, 480p'],
      'basic'    => ['Basic',    249, '1 screen, 720p'],
      'standard' => ['Standard', 449, '2 screens, 1080p'],
      'premium'  => ['Premium',  549, '4 screens, 4K'],
    ]],
  'manila_water' => ['name' => 'Manila Water', 'color' => '#0284c7', 'glyph' => 'drop', 'category' => 'Utilities', 'tag' => 'Water utility',
    'plans' => [
      'residential' => ['Residential water bill', 480.50, 'Monthly bill for your household'],
    ]],
  'globe' => ['name' => 'Globe Telecom', 'color' => '#4f46e5', 'glyph' => 'globe', 'category' => 'Internet & Postpaid', 'tag' => 'Internet & postpaid',
    'plans' => [
      'p999'  => ['Postpaid Plan 999',  999,  'Data plus unlimited calls'],
      'p1499' => ['Postpaid Plan 1499', 1499, 'More data and streaming perks'],
      'p2199' => ['Postpaid Plan 2199', 2199, 'Home internet plus mobile line'],
    ]],
];

// Sample accounts for the demo "Sign in with Google / Apple" screens (no real Google or Apple is used)
const SOCIAL = [
  'google' => ['label' => 'Google', 'accounts' => ['beepo' => ['Beepo B.', 'beepo@gmail.com'], 'nathaniel' => ['Nathaniel R.', 'nathaniel@gmail.com']]],
  'apple'  => ['label' => 'Apple',  'accounts' => ['beepo' => ['Beepo B.', 'beepo@icloud.com'], 'nathaniel' => ['Nathaniel R.', 'nathaniel@icloud.com']]],
];

function partner_logo($key, $size = 44) {
    $p = PARTNERS[$key] ?? null;
    if (!$p) return '';
    $icons = [
      'note'  => '<path d="M9 18V6l10-2v12"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="16.5" cy="16" r="2.5"/>',
      'n'     => '<path d="M7 20V4l10 16V4"/>',
      'drop'  => '<path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11z"/>',
      'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
    ];
    $i = (int)round($size * .55);
    return '<span style="width:' . $size . 'px;height:' . $size . 'px;background:' . $p['color'] . '" class="shrink-0 rounded-full inline-flex items-center justify-center text-white">'
         . '<svg viewBox="0 0 24 24" width="' . $i . '" height="' . $i . '" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' . $icons[$p['glyph']] . '</svg></span>';
}
