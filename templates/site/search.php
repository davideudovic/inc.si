<?php /** Search results (SiteController::renderSearch). Snippets are escaped HTML with <mark> from App\Cms\Search. */
use App\Core\{View, Format, Icons}; ?>
<div class="content">
    <header class="section-head search-head">
        <h1 class="page-title">Iskanje</h1>
        <form class="search-form" action="/iskanje" method="get" role="search">
            <label class="visually-hidden" for="search-page-q">Iskani pojem</label>
            <input type="search" id="search-page-q" name="q" value="<?= View::e($query) ?>" maxlength="<?= \App\Cms\Search::MAX_QUERY ?>"
                   placeholder="Npr. obveznice, zlato, pokojnina" autocomplete="off" enterkeyhint="search"<?= $query === '' ? ' autofocus' : '' ?>>
            <button type="submit" class="btn btn-primary"><?= Icons::svg('search', 20) ?><span>Išči</span></button>
        </form>
        <?php if ($query !== ''): ?>
        <p class="search-count" role="status"><?= $total ? $total . ' ' . ([1 => 'zadetek', 2 => 'zadetka', 3 => 'zadetki', 4 => 'zadetki'][$total % 100] ?? 'zadetkov') : 'Ni zadetkov' ?> za »<?= View::e($query) ?>«</p>
        <?php endif; ?>
    </header>

    <?php if ($query !== '' && !$results): ?>
    <div class="empty-state"><strong>Nič ne ustreza iskanju</strong>Poskusite z drugo ali krajšo besedo ali pa poglejte <a href="/objave">vse objave</a>.</div>
    <?php elseif ($results): ?>
    <ol class="search-results">
        <?php foreach ($results as $r): ?>
        <li class="search-result<?= $r['image'] ? ' has-image' : '' ?>">
            <?php if ($r['image']): ?><a class="search-result-image" href="<?= View::e($r['path']) ?>" tabindex="-1" aria-hidden="true"><img src="<?= View::e($r['image']) ?>" alt="" loading="lazy" width="640" height="360"></a><?php endif; ?>
            <div class="search-result-body">
            <p class="article-meta"><span><?= View::e($r['category_name']) ?></span><?php if ($r['show_date'] && $r['published_at']): ?><time datetime="<?= View::e(date('c', strtotime($r['published_at'] . ' UTC'))) ?>"><?= View::e(Format::date($r['published_at'])) ?></time><?php endif; ?></p>
            <h2><a href="<?= View::e($r['path']) ?>"><?= View::e($r['title']) ?></a></h2>
            <?php if ($r['snippet'] !== ''): ?><p><?= $r['snippet'] ?></p><?php endif; ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ol>
    <?php include __DIR__ . '/partials/pagination.php'; ?>
    <?php endif; ?>
</div>
