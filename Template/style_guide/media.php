<?php
$art = static fn (int $width, int $height, string $from, string $to): string => 'data:image/svg+xml,' . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' ' . $height . '">'
    . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
    . '<stop offset="0" stop-color="' . $from . '"/><stop offset="1" stop-color="' . $to . '"/>'
    . '</linearGradient></defs><rect width="100%" height="100%" fill="url(#g)"/></svg>'
);
$contract = <<<'HTML'
<ul data-slot="media-grid" data-layout="grid|strip" aria-label="…">
  <li data-slot="media-card" data-ratio="square|poster">
    <a data-slot="media-card-link" href="…">                <!-- optional: absent = not a link -->
      <span data-slot="media-card-art"><img src="…" alt="" loading="lazy" decoding="async"></span>
                                                         <!-- an empty media-card-art is the placeholder -->
      <span data-slot="media-card-title">…</span>
    </a>
    <span data-slot="media-card-meta">…</span>            <!-- zero or more -->
    <span data-slot="pill" data-tone="neutral">…</span>   <!-- optional, kit core pill -->
    <a data-slot="media-card-action" href="…">…</a>       <!-- optional, never inside the link -->
  </li>
</ul>

<div data-slot="stage" data-kind="hero">                <!-- no tabindex: a hero is not focusable -->
  <img data-slot="media-hero-art" src="…" alt="">
  <div data-slot="media-hero-body"><h2>…</h2><p>…</p>…</div>
</div>

<nav data-slot="pager" aria-label="Pagination">
  <span>…range…</span>
  <div><a href="…" rel="prev">Previous</a><a href="…" rel="next">Next</a></div>
</nav>
HTML;
?>
<section id="style-guide-media">
    <h3><?= t('Media') ?></h3>
    <p><?= t('Request the media module and write this markup in your own templates. It loads float, so the hero is a dark stage in every theme.') ?></p>

    <h4><?= t('Grid') ?></h4>
    <ul data-slot="media-grid" data-layout="grid" aria-label="<?= $this->text->e(t('Albums')) ?>">
        <li data-slot="media-card" data-ratio="square">
            <a data-slot="media-card-link" href="#style-guide-media">
                <span data-slot="media-card-art"><img src="<?= $this->text->e($art(144, 144, '#24435c', '#d5b894')) ?>" alt="" loading="lazy" decoding="async"></span>
                <span data-slot="media-card-title"><?= t('Low Tide') ?></span>
            </a>
            <span data-slot="media-card-meta"><?= t('The Hudson Line') ?></span>
            <span data-slot="media-card-meta">2024</span>
            <a data-slot="media-card-action" href="#style-guide-media"><?= t('Play') ?></a>
        </li>
        <li data-slot="media-card" data-ratio="square">
            <a data-slot="media-card-link" href="#style-guide-media">
                <span data-slot="media-card-art"><img src="<?= $this->text->e($art(144, 144, '#5c2443', '#94b8d5')) ?>" alt="" loading="lazy" decoding="async"></span>
                <span data-slot="media-card-title"><?= t('River Road') ?></span>
            </a>
            <span data-slot="media-card-meta">2021</span>
            <a data-slot="media-card-action" href="#style-guide-media"><?= t('Play') ?></a>
        </li>
        <li data-slot="media-card" data-ratio="square">
            <a data-slot="media-card-link" href="#style-guide-media">
                <span data-slot="media-card-art"></span>
                <span data-slot="media-card-title"><?= t('Untitled demo') ?></span>
            </a>
            <span data-slot="media-card-meta"><?= t('No artwork') ?></span>
        </li>
    </ul>

    <h4><?= t('Strip') ?></h4>
    <ul data-slot="media-grid" data-layout="strip" aria-label="<?= $this->text->e(t('Arcade')) ?>">
        <?php foreach ([[t('Ferry Run'), '1P', '#1b3a2f', '#c9d58f'], [t('Pier Patrol'), '1–4P', '#3a1b2f', '#d5a58f'], [t('Lighthouse'), '1P', '#1b2f3a', '#8fc2d5'], [t('Tugboat Derby'), '1–4P', '#2f2a1b', '#d5c38f']] as [$title, $players, $from, $to]): ?>
        <li data-slot="media-card" data-ratio="poster">
            <a data-slot="media-card-link" href="#style-guide-media">
                <span data-slot="media-card-art"><img src="<?= $this->text->e($art(400, 600, $from, $to)) ?>" alt="" loading="lazy" decoding="async"></span>
                <span data-slot="media-card-title"><?= $this->text->e($title) ?></span>
            </a>
            <span data-slot="media-card-meta"><?= t('Your best') ?> 640</span>
            <span data-slot="pill" data-tone="neutral"><?= $this->text->e($players) ?></span>
        </li>
        <?php endforeach ?>
    </ul>

    <h4><?= t('Hero') ?></h4>
    <div data-slot="stage" data-kind="hero">
        <img data-slot="media-hero-art" src="<?= $this->text->e($art(2100, 900, '#0e2233', '#d5b894')) ?>" alt="">
        <div data-slot="media-hero-body">
            <h2><?= t('Ferry Run') ?></h2>
            <p><?= t('Cross the river before the tide turns.') ?></p>
            <a class="btn btn-blue" href="#style-guide-media"><?= t('Play') ?></a>
        </div>
    </div>

    <h4><?= t('Pager') ?></h4>
    <nav data-slot="pager" aria-label="Pagination">
        <span><?= t('%d–%d of %d', 25, 48, 120) ?></span>
        <div><a href="#style-guide-media" rel="prev"><?= t('Previous') ?></a><a href="#style-guide-media" rel="next"><?= t('Next') ?></a></div>
    </nav>

    <h4><?= t('Markup contract') ?></h4>
    <pre><code><?= $this->text->e($contract) ?></code></pre>
</section>
