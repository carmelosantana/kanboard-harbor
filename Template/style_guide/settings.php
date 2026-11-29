<section id="settings">
    <h2><?= t('Settings') ?></h2>

    <div data-slot="settings-page" data-layout="split">
        <div data-slot="settings-intro">
            <p><?= t('Resend · Email delivery settings') ?></p>
        </div>
        <form method="post" action="<?= $saveUrl ?>" data-settings-form>
            <?= $this->form->csrf() ?>
            <section data-slot="settings-section" id="style-guide-resend-key">
                <header><h3><?= t('API key') ?></h3></header>
                <div data-part="body">
                    <div data-slot="setting" data-kind="secret" data-width="lg">
                        <label for="form-api_key"><?= t('API key') ?> <span data-part="source"><?= t('Stored') ?></span></label>
                        <p class="form-help" data-part="desc" id="style-guide-resend-key-desc"><?= t('Leave the field blank to keep the stored key.') ?></p>
                        <div data-part="control">
                            <div data-slot="secret" data-state="stored">
                                <div data-part="current">
                                    <code>re_••••4f2a</code>
                                    <button type="button" class="btn" data-action="replace"><?= t('Replace') ?></button>
                                    <button type="button" class="btn" data-action="remove"><?= t('Remove') ?></button>
                                </div>
                                <div data-part="entry" data-collapsed>
                                    <?= $this->form->password('api_key', [], [], ['autocomplete="new-password"', 'aria-describedby="style-guide-resend-key-desc"']) ?>
                                    <button type="button" class="btn" data-action="reveal" aria-pressed="false" aria-controls="form-api_key"><?= t('Show') ?></button>
                                </div>
                                <?= $this->form->hidden('api_key_remove', ['api_key_remove' => '0']) ?>
                            </div>
                            <div data-slot="test-action">
                                <button type="button" class="btn" disabled><?= t('Test key') ?></button>
                                <output role="status" data-state="ok"><?= t('Sample response: key accepted.') ?></output>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <section data-slot="settings-section" id="style-guide-resend-sender">
                <header><h3><?= t('Sender') ?></h3></header>
                <div data-part="body">
                    <div data-slot="setting" data-width="md">
                        <?= $this->form->label(t('From address'), 'from_address') ?>
                        <p class="form-help" data-part="desc" id="style-guide-resend-sender-desc"><?= t('Use an address on a verified domain. Leave blank to use the address from Email settings.') ?></p>
                        <div data-part="control">
                            <?= $this->form->email('from_address', ['from_address' => 'notifications@example.com'], [], ['aria-describedby="style-guide-resend-sender-desc"']) ?>
                            <p data-part="error" hidden></p>
                        </div>
                    </div>
                </div>
            </section>
            <div class="form-actions" data-slot="save-bar">
                <span data-part="state" role="status"><?= t('All changes saved') ?></span>
                <button type="button" class="btn" data-action="discard"><?= t('Discard') ?></button>
                <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
            </div>
        </form>
    </div>

    <div data-slot="settings-page" data-layout="indexed">
        <div data-slot="settings-intro">
            <p><?= t('Vault · Unlocking, sharing and audit settings') ?></p>
        </div>
        <nav data-slot="settings-index" aria-label="<?= t('Vault sections') ?>"></nav>
        <form method="post" action="<?= $saveUrl ?>" data-settings-form>
            <?= $this->form->csrf() ?>
            <section data-slot="settings-section" id="style-guide-vault-unlocking">
                <header><h3><?= t('Unlocking') ?></h3></header>
                <div data-part="body">
                    <div data-slot="setting" data-kind="toggle">
                        <label for="style-guide-vault-hardware"><?= t('Require two hardware keys') ?></label>
                        <p class="form-help" data-part="desc" id="style-guide-vault-hardware-desc"><?= t('Users with fewer than two keys are asked to enroll another before unlocking.') ?></p>
                        <div data-part="control">
                            <input type="checkbox" id="style-guide-vault-hardware" name="require_hardware_keys" value="1" role="switch" data-slot="switch" aria-describedby="style-guide-vault-hardware-desc">
                        </div>
                    </div>
                    <div data-slot="setting" data-width="xs">
                        <?= $this->form->label(t('Idle timeout'), 'idle_timeout') ?>
                        <p class="form-help" data-part="desc" id="style-guide-vault-idle-desc"><?= t('Locks the vault after 5 to 60 minutes of inactivity.') ?></p>
                        <div data-part="control">
                            <span data-part="with-unit">
                                <?= $this->form->number('idle_timeout', ['idle_timeout' => '45'], [], ['min="5"', 'max="60"', 'required', 'aria-describedby="style-guide-vault-idle-desc"']) ?>
                                <?= t('minutes') ?>
                            </span>
                            <p data-part="error" hidden></p>
                        </div>
                    </div>
                </div>
            </section>
            <section data-slot="settings-section" id="style-guide-vault-sharing">
                <header><h3><?= t('Sharing') ?></h3></header>
                <div data-part="body">
                    <div data-slot="setting" data-kind="list" data-width="full">
                        <?= $this->form->label(t('Trusted proxy addresses'), 'trusted_proxies') ?>
                        <p class="form-help" data-part="desc" id="style-guide-vault-proxies-desc"><?= t('Enter one IP address or CIDR range per line. Leave blank to trust no proxy.') ?></p>
                        <div data-part="control">
                            <div data-slot="list-editor">
                                <?= $this->form->textarea('trusted_proxies', ['trusted_proxies' => '192.0.2.0/24'], [], ['rows="3"', 'spellcheck="false"', 'aria-describedby="style-guide-vault-proxies-desc"']) ?>
                            </div>
                            <p data-part="error" hidden></p>
                        </div>
                    </div>
                </div>
            </section>
            <section data-slot="settings-section" id="style-guide-vault-audit">
                <header><h3><?= t('Audit') ?></h3></header>
                <div data-part="body">
                    <div data-slot="setting" data-width="xs">
                        <?= $this->form->label(t('Audit retention'), 'audit_retention') ?>
                        <p class="form-help" data-part="desc" id="style-guide-vault-audit-desc"><?= t('The nightly job deletes older audit entries. Enter 1 to 3,650 days.') ?></p>
                        <div data-part="control">
                            <span data-part="with-unit">
                                <?= $this->form->number('audit_retention', ['audit_retention' => '365'], [], ['min="1"', 'max="3650"', 'required', 'aria-describedby="style-guide-vault-audit-desc"']) ?>
                                <?= t('days') ?>
                            </span>
                            <p data-part="error" hidden></p>
                        </div>
                    </div>
                </div>
            </section>
            <div class="form-actions" data-slot="save-bar">
                <span data-part="state" role="status"><?= t('All changes saved') ?></span>
                <button type="button" class="btn" data-action="discard"><?= t('Discard') ?></button>
                <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
            </div>
        </form>

        <section data-slot="settings-section" data-variant="extra" id="style-guide-vault-checks" data-own-actions>
            <header><h3><?= t('Deployment checks') ?> <span data-part="extra-tag">Vault</span></h3></header>
            <div data-part="body">
                <dl data-slot="fact-list">
                    <dt><?= t('Server sharing') ?></dt><dd><?= t('On') ?></dd><dd></dd>
                    <dt><?= t('Server key file') ?></dt><dd><code>/var/lib/kanboard/vault-server.key</code></dd><dd><span data-part="source">config.php</span></dd>
                </dl>
                <ul data-slot="check-list">
                    <li><?= t('Application URL uses HTTPS.') ?></li>
                    <li data-state="warn"><?= t('Check that database backups exclude the server key file.') ?></li>
                </ul>
            </div>
        </section>

        <section data-slot="settings-section" data-variant="extra" id="style-guide-vault-entries" data-own-actions>
            <header><h3><?= t('Orphaned entries') ?> <span data-part="extra-tag">Vault</span></h3></header>
            <div data-part="body">
                <div data-slot="record-list">
                    <div data-part="record">
                        <div data-part="title"><?= t('Entry #%d', 12) ?></div>
                        <div data-part="meta"><?= t('Owner deleted 3 days ago') ?></div>
                    </div>
                </div>
            </div>
        </section>

        <section data-slot="settings-section" data-tone="danger" id="style-guide-vault-danger" data-own-actions>
            <header><h3><?= t('Danger zone') ?></h3></header>
            <div data-part="body">
                <div data-slot="setting" data-kind="action">
                    <span data-part="label"><?= t('Turn server sharing off') ?></span>
                    <p class="form-help" data-part="desc" id="style-guide-vault-danger-desc"><?= t('In Vault, this deletes every Server share. Owners have to share entries again.') ?></p>
                    <div data-part="control">
                        <button type="button" class="btn" data-variant="danger-outline" command="show-modal" commandfor="style-guide-settings-confirm" aria-describedby="style-guide-vault-danger-desc"><?= t('Turn off…') ?></button>
                    </div>
                </div>
            </div>
            <dialog class="float" id="style-guide-settings-confirm" data-slot="typed-confirm" data-phrase="turn off" aria-labelledby="style-guide-settings-confirm-title">
                <h2 id="style-guide-settings-confirm-title"><?= t('Turn server sharing off?') ?></h2>
                <p><?= t('This example returns to the style guide without changing Vault settings.') ?></p>
                <form method="post" action="<?= $confirmUrl ?>">
                    <?= $this->form->csrf() ?>
                    <label><?= t('Type “turn off” to confirm') ?>
                        <input type="text" name="confirmation" data-slot="control" required autocomplete="off" autocapitalize="off" spellcheck="false">
                    </label>
                    <div class="form-actions">
                        <button type="button" class="btn" data-confirm-cancel command="close" commandfor="style-guide-settings-confirm"><?= t('Cancel') ?></button>
                        <button type="submit" class="btn btn-red" disabled><?= t('Confirm sample') ?></button>
                    </div>
                </form>
            </dialog>
        </section>
    </div>
</section>
