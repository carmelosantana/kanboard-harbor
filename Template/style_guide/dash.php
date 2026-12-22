<?php
$days = [t('Mon'), t('Tue'), t('Wed'), t('Thu'), t('Fri'), t('Sat'), t('Sun')];
$ms = static fn (int|float $value): string => number_format((float) $value) . ' ms';
?>
<section id="style-guide-dash">
    <h3><?= t('Dashboard figures') ?></h3>
    <div class="kd">
        <article class="kd-card kd-flush">
            <div class="kd-kpis">
                <?= $this->dash->kpi(t('Uptime'), '99.4%', t('one gap'), '#style-guide-dash', true) ?>
                <?= $this->dash->kpi(t('Response'), '142 ms', t('median')) ?>
                <?= $this->dash->kpi(t('Checks'), '10,080') ?>
            </div>
            <?= $this->dash->chart([
                'name' => t('This week'),
                'labels' => $days,
                'values' => [142, 138, 151, null, 212, 160, 118],
                'compare' => ['name' => t('Last week'), 'values' => [130, 136, 128, 133, 140, 139, 131]],
                'partial' => t('Today so far'),
                'marks' => [['at' => 4, 'text' => t('Deployed 2.4.0')]],
                'bands' => [['from' => 2, 'to' => 3, 'text' => t('Checker stopped')]],
                'format' => $ms,
                'caption' => t('UTC'),
                'labelHeading' => t('Day'),
            ]) ?>
        </article>
    </div>
</section>

<section>
    <h3><?= t('Dashboard pieces') ?></h3>
    <div class="kd kd-grid">
        <p>
            <?= $this->dash->change(120, 100) ?>
            <?= $this->dash->change(120, 100, true) ?>
            <?= $this->dash->badge(t('Up'), 'good') ?>
            <?= $this->dash->badge(t('Down'), 'bad') ?>
            <?= $this->dash->badge(t('Not checked')) ?>
        </p>
        <?= $this->dash->share([
            ['label' => t('Phone'), 'value' => 58],
            ['label' => t('Desktop'), 'value' => 36],
            ['label' => t('Tablet'), 'value' => 6],
        ], t('Devices')) ?>
        <div class="kd-site"><span class="kd-sn">example.com</span><span class="kd-sv"><b>142 ms</b></span><?= $this->dash->spark([142, 138, 151, null, 212, 160, 118]) ?></div>
        <?= $this->dash->chart(['name' => t('Response'), 'labels' => $days, 'values' => []]) ?>
    </div>
</section>
