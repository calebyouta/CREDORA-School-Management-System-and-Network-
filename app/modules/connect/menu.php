<?php
/** Menu (SRS 16.3): every Connect area as a shortcut grid — the phone's main navigation. */
$me = require_pu();
connect_layout_start(t('Menu'));
$photo = user_photo_of((int)$me['id']);
echo '<div class="cx-narrow"><h1 class="cx-page-title">' . e(t('Menu')) . '</h1>';
echo '<a class="cx-card cx-menu-me" href="' . e(url('connect/profile', ['id' => $me['id']])) . '">' . avatar($photo, $me['name'], 48) . '<span><strong>' . e($me['name']) . '</strong><small>' . e(t('See your profile')) . '</small></span><i class="bi bi-chevron-right ms-auto"></i></a>';
echo '<div class="cx-menu-grid">';
foreach (connect_menu_items($me) as [$l, $r, $ic, $c, $p]) echo '<a class="cx-card cx-menu-tile" href="' . e(url($r, $p)) . '">' . cx_icon($ic, $c, 40) . '<span>' . e(t($l)) . '</span></a>';
echo '<a class="cx-card cx-menu-tile" href="' . e(url('connect/billing')) . '">' . cx_icon('gem', '#0EA5E9', 40) . '<span>' . e(t('Plans & billing')) . '</span></a>';
echo '</div><form method="post" action="' . e(url('connect/auth', ['a' => 'logout'])) . '" class="mt-3">' . csrf_field() . '<button class="btn cx-btn-grey w-100"><i class="bi bi-box-arrow-right"></i> ' . e(t('Sign out')) . '</button></form></div>';
connect_layout_end();
