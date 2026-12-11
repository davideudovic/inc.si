<?php use App\Core\View;
/** Daily views and visitors chart (admin.js draws it with ApexCharts). Expects $chartDays (Stats::daily rows). */
$data = ['days' => array_column($chartDays, 'day'), 'views' => array_column($chartDays, 'views'), 'visitors' => array_column($chartDays, 'visitors')];
?>
<div class="stats-chart" data-stats-chart="<?= View::e(json_encode($data)) ?>" role="img" aria-label="Page views and visitors per day">
    <noscript>Turn on JavaScript to see the chart.</noscript>
</div>
