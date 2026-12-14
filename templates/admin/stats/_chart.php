<?php use App\Core\View;
/** Views and visitors chart (admin.js draws it with ApexCharts). Expects $chartDays (Stats::daily rows, or Stats::hourly with $chartHourly = true). */
$data = ['days' => array_column($chartDays, 'day'), 'views' => array_column($chartDays, 'views'), 'visitors' => array_column($chartDays, 'visitors'), 'hourly' => !empty($chartHourly)];
?>
<div class="stats-chart" data-stats-chart="<?= View::e(json_encode($data)) ?>" role="img" aria-label="Page views and visitors per <?= empty($chartHourly) ? 'day' : 'hour' ?>">
    <noscript>Turn on JavaScript to see the chart.</noscript>
</div>
