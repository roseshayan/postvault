<?php
/**
 * Main admin layout shell for PostVault.
 *
 * @package PostVault
 */

defined('ABSPATH') || exit;

$tabs = [
    'dashboard' => ['label' => __('Dashboard', 'postvault'), 'icon' => 'ri-dashboard-3-line'],
    'export'    => ['label' => __('New Export', 'postvault'), 'icon' => 'ri-archive-drawer-line'],
    'archives'  => ['label' => __('Archives', 'postvault'), 'icon' => 'ri-folder-zip-line'],
    'schedules' => ['label' => __('Schedules', 'postvault'), 'icon' => 'ri-calendar-schedule-line'],
    'logs'      => ['label' => __('Logs', 'postvault'), 'icon' => 'ri-file-list-3-line'],
    'importer'  => ['label' => __('PHP Importer', 'postvault'), 'icon' => 'ri-code-s-slash-line'],
    'settings'  => ['label' => __('Settings', 'postvault'), 'icon' => 'ri-settings-4-line'],
];

$dir_attr = $is_rtl ? 'rtl' : 'ltr';
?>
<div class="postvault-wrap <?php echo $is_rtl ? 'is-rtl' : 'is-ltr'; ?>" dir="<?php echo esc_attr($dir_attr); ?>">
    <header class="pv-header">
        <div class="pv-brand">
            <img src="<?php echo esc_url(POSTVAULT_URL . 'assets/images/postvault-icon.svg'); ?>" alt="<?php echo esc_attr($brand_name); ?>" class="pv-brand-mark" width="44" height="44">
            <div>
                <div class="pv-brand-title-row">
                    <h1 class="pv-brand-title"><?php echo esc_html($brand_name); ?></h1>
                    <span class="pv-version-pill">v<?php echo esc_html(POSTVAULT_VERSION); ?></span>
                    <span class="pv-license-pill <?php echo !empty($license['valid']) ? 'is-valid' : 'is-inactive'; ?>">
                        <i class="<?php echo !empty($license['valid']) ? 'ri-shield-check-line' : 'ri-shield-line'; ?>"></i>
                        <?php echo !empty($license['valid']) ? esc_html__('Ready', 'postvault') : esc_html__('License Required', 'postvault'); ?>
                    </span>
                </div>
                <p class="pv-brand-subtitle"><?php esc_html_e('Commercial WordPress content backup & custom PHP migration engine', 'postvault'); ?></p>
            </div>
        </div>
        <div class="pv-header-actions">
            <button type="button" class="pv-btn pv-btn-ghost pv-tab-trigger" data-tab="importer">
                <i class="ri-terminal-box-line"></i>
                <span><?php esc_html_e('Import SDK', 'postvault'); ?></span>
            </button>
            <button type="button" class="pv-btn pv-btn-primary pv-tab-trigger" data-tab="export">
                <i class="ri-download-cloud-2-line"></i>
                <span><?php esc_html_e('New Backup', 'postvault'); ?></span>
            </button>
        </div>
    </header>

    <nav class="pv-tabs" role="tablist" aria-label="<?php esc_attr_e('PostVault sections', 'postvault'); ?>">
        <?php foreach ($tabs as $slug => $tab) : ?>
            <button
                type="button"
                role="tab"
                class="pv-tab <?php echo $active_tab === $slug ? 'is-active' : ''; ?>"
                data-tab="<?php echo esc_attr($slug); ?>"
                aria-selected="<?php echo $active_tab === $slug ? 'true' : 'false'; ?>"
            >
                <i class="<?php echo esc_attr($tab['icon']); ?>"></i>
                <span><?php echo esc_html($tab['label']); ?></span>
                <?php if ($slug === 'archives' && !empty($archives)) : ?>
                    <span class="pv-tab-count"><?php echo esc_html((string) count($archives)); ?></span>
                <?php endif; ?>
            </button>
        <?php endforeach; ?>
    </nav>

    <main class="pv-main">
        <section class="pv-panel <?php echo $active_tab === 'dashboard' ? 'is-active' : ''; ?>" data-panel="dashboard">
            <?php include POSTVAULT_DIR . 'templates/admin/tab-dashboard.php'; ?>
        </section>

        <section class="pv-panel <?php echo $active_tab === 'export' ? 'is-active' : ''; ?>" data-panel="export">
            <?php include POSTVAULT_DIR . 'templates/admin/tab-export.php'; ?>
        </section>

        <section class="pv-panel <?php echo $active_tab === 'archives' ? 'is-active' : ''; ?>" data-panel="archives">
            <?php include POSTVAULT_DIR . 'templates/admin/tab-archives.php'; ?>
        </section>

        <section class="pv-panel <?php echo $active_tab === 'schedules' ? 'is-active' : ''; ?>" data-panel="schedules">
            <?php include POSTVAULT_DIR . 'templates/admin/tab-schedules.php'; ?>
        </section>

        <section class="pv-panel <?php echo $active_tab === 'logs' ? 'is-active' : ''; ?>" data-panel="logs">
            <?php include POSTVAULT_DIR . 'templates/admin/tab-logs.php'; ?>
        </section>

        <section class="pv-panel <?php echo $active_tab === 'importer' ? 'is-active' : ''; ?>" data-panel="importer">
            <?php include POSTVAULT_DIR . 'templates/admin/tab-importer.php'; ?>
        </section>

        <section class="pv-panel <?php echo $active_tab === 'settings' ? 'is-active' : ''; ?>" data-panel="settings">
            <?php include POSTVAULT_DIR . 'templates/admin/tab-settings.php'; ?>
        </section>
    </main>

    <footer class="pv-footer">
        <span><i class="ri-lock-2-line"></i> <?php esc_html_e('Protected local backup storage with SHA-256 integrity verification.', 'postvault'); ?></span>
        <span class="pv-footer-right">
            <a href="https://devshayan.ir" target="_blank" rel="noopener noreferrer" class="pv-footer-link"><?php esc_html_e('Shayan Namayandeh', 'postvault'); ?></a>
            <span class="pv-mono">PostVault v<?php echo esc_html(POSTVAULT_VERSION); ?></span>
        </span>
    </footer>

    <div id="pv-modal" class="pv-modal" hidden>
        <div class="pv-modal-backdrop" data-modal-close></div>
        <div class="pv-modal-dialog" role="dialog" aria-modal="true">
            <div class="pv-modal-header">
                <h3 id="pv-modal-title"><?php esc_html_e('Details', 'postvault'); ?></h3>
                <button type="button" class="pv-icon-btn" data-modal-close aria-label="<?php esc_attr_e('Close', 'postvault'); ?>">
                    <i class="ri-close-line"></i>
                </button>
            </div>
            <div id="pv-modal-body" class="pv-modal-body"></div>
        </div>
    </div>

    <div id="pv-toasts" class="pv-toasts" aria-live="polite"></div>
</div>
