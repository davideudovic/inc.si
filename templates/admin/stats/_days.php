<?php use App\Core\{View, Format}; use App\Cms\Stats;
/** Table of days, newest first. Expects $tableDays. */ ?>
<table class="table stats-days">
    <thead><tr><th>Day</th><th class="num">Page views</th><th class="num">Visitors</th><th class="num">Sessions</th><th class="num">Avg. time on page</th></tr></thead>
    <tbody>
    <?php foreach (array_reverse($tableDays) as $d): ?>
        <tr><td class="nowrap"><?= View::e(date('j. n.', strtotime($d['day']))) ?> <span class="muted small"><?= ['ned', 'pon', 'tor', 'sre', 'čet', 'pet', 'sob'][(int) date('w', strtotime($d['day']))] ?></span></td>
            <td class="num"><?= Format::number($d['views']) ?></td><td class="num"><?= Format::number($d['visitors']) ?></td>
            <td class="num"><?= Format::number($d['sessions']) ?></td><td class="num"><?= Stats::duration($d['avg_s']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th>Total</th><th class="num"><?= Format::number(array_sum(array_column($tableDays, 'views'))) ?></th>
        <th class="num"><?= Format::number(array_sum(array_column($tableDays, 'visitors'))) ?></th><th class="num"><?= Format::number(array_sum(array_column($tableDays, 'sessions'))) ?></th><th></th></tr></tfoot>
</table>
