<?php
// Give the fixed tab bar its own viewport and keep it out of the live phone script.
ob_start();
?>
<!doctype html>
<html class="theme-light">
<head>
    <meta charset="utf-8">
    <title>Phone kit preview</title>
    <?= $this->asset->css('assets/css/vendor.min.css') ?>
    <?= $this->asset->css('assets/css/light.min.css') ?>
    <?= $this->asset->css('plugins/Harbor/Assets/css/tokens.css') ?>
    <?= $this->asset->css('plugins/Harbor/Assets/css/kit.css') ?>
    <?= $this->asset->css('plugins/Harbor/Assets/css/kit-phone.css') ?>
</head>
<body>
    <section>
        <nav data-slot="tab-bar" aria-label="Example tab bar">
            <button type="button" data-slot="tab" data-tab="dashboard" disabled><i class="fa fa-dashboard" aria-hidden="true"></i> Dashboard</button>
            <button type="button" data-slot="tab" data-tab="boards" aria-current="page" disabled><i class="fa fa-columns" aria-hidden="true"></i> Boards</button>
            <button type="button" data-slot="tab" data-tab="search" disabled><i class="fa fa-search" aria-hidden="true"></i> Search</button>
            <button type="button" data-slot="tab" data-tab="new" aria-controls="harbor-phone-new" aria-haspopup="dialog" disabled><i class="fa fa-plus" aria-hidden="true"></i> New</button>
            <button type="button" data-slot="tab" data-tab="me" aria-controls="harbor-phone-me" aria-haspopup="dialog" disabled><i class="fa fa-user" aria-hidden="true"></i> Me</button>
        </nav>
        <div data-slot="column-switcher">
            <button type="button" data-part="prev" aria-label="<?= $this->text->e(t('Previous column')) ?>" disabled>‹</button>
            <div role="status"><span data-part="label">In progress</span><span data-part="count">3</span></div>
            <button type="button" data-part="next" aria-label="<?= $this->text->e(t('Next column')) ?>" disabled>›</button>
        </div>
        <div id="harbor-phone-me" data-slot="phone-sheet" role="dialog" aria-label="Me">
            <h2>Me</h2>
            <ul data-part="menu"><li>My profile</li></ul>
            <h2>Apps</h2>
            <ul data-part="apps"><li>Audit log</li></ul>
        </div>
        <div id="harbor-phone-new" data-slot="phone-sheet" role="dialog" aria-labelledby="example-new-heading">
            <h2 id="example-new-heading">New task in</h2>
            <ul data-part="projects"><li>Website</li><li>Operations</li></ul>
        </div>
    </section>
</body>
</html>
<?php $preview = ob_get_clean(); ?>

<section id="style-guide-phone">
    <h3><?= t('Phone') ?></h3>
    <iframe title="<?= $this->text->e(t('Phone kit preview')) ?>" width="320" height="320" sandbox="allow-same-origin"
        style="border: 1px solid var(--border, #ddd); border-radius: var(--radius-lg, .5rem)"
        srcdoc="<?= htmlspecialchars($preview, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></iframe>
    <p>Open approval and consent flows in the same window with a return URL. Avoid <code>window.open</code>.</p>
</section>
