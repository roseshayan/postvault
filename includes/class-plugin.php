<?php
/**
 * Central service container and plugin bootstrapper for PostVault.
 *
 * @package PostVault
 */

namespace PostVault;

use PostVault\Admin\AdminMenu;
use PostVault\Admin\AjaxController;
use PostVault\Admin\DownloadController;
use PostVault\Cron\Scheduler;
use PostVault\Export\ExportManager;
use PostVault\Jobs\ArchiveManager;
use PostVault\Jobs\DryRun;
use PostVault\Jobs\JobRunner;
use PostVault\License\LicenseManager;

defined('ABSPATH') || exit;

final class Plugin
{
    /** @var Plugin|null */
    private static $instance = null;

    /** @var Database */
    private $db;

    /** @var Storage */
    private $storage;

    /** @var Logger */
    private $logger;

    /** @var Diagnostics */
    private $diagnostics;

    /** @var MediaExtractor */
    private $media_extractor;

    /** @var MediaFetcher */
    private $media_fetcher;

    /** @var PostExtractor */
    private $post_extractor;

    /** @var ExportManager */
    private $export_manager;

    /** @var JobRunner */
    private $runner;

    /** @var DryRun */
    private $dry_run;

    /** @var ArchiveManager */
    private $archives;

    /** @var Scheduler */
    private $scheduler;

    /** @var LicenseManager */
    private $license;

    /** @var AdminMenu */
    private $admin_menu;

    /** @var AjaxController */
    private $ajax;

    /** @var DownloadController */
    private $downloads;

    /** @var bool */
    private $booted = false;

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $this->db = new Database();
        $this->storage = new Storage();
        $this->logger = new Logger($this->db);
        $this->diagnostics = new Diagnostics($this->storage);

        $rewriter = new UrlRewriter();
        $markdown = new HtmlToMarkdown();

        $this->media_extractor = new MediaExtractor();
        $this->media_fetcher = new MediaFetcher($this->db, $this->logger);
        $this->post_extractor = new PostExtractor($this->media_extractor, $rewriter, $markdown);
        $this->export_manager = new ExportManager($this->db, $markdown);

        $this->runner = new JobRunner(
            $this->db,
            $this->storage,
            $this->logger,
            $this->post_extractor,
            $this->media_fetcher,
            $this->export_manager
        );
        $this->dry_run = new DryRun($this->media_extractor, $this->post_extractor);
        $this->archives = new ArchiveManager($this->db, $this->storage, $this->logger);
        $this->scheduler = new Scheduler($this->db, $this->runner, $this->archives, $this->storage, $this->logger);
        $this->license = new LicenseManager();

        $this->admin_menu = new AdminMenu($this);
        $this->ajax = new AjaxController($this);
        $this->downloads = new DownloadController($this);
    }

    public function boot(): void
    {
        if ($this->booted) {
            return;
        }
        $this->booted = true;

        Installer::maybe_upgrade();
        I18n::load_textdomain();
        $this->scheduler->register_hooks();

        if (is_admin()) {
            $this->admin_menu->register_hooks();
            $this->ajax->register_hooks();
            $this->downloads->register_hooks();

            add_filter('plugin_action_links_' . POSTVAULT_BASENAME, [$this, 'action_links']);
        }
    }

    /**
     * @param string[] $links
     * @return string[]
     */
    public function action_links(array $links): array
    {
        $url = admin_url('admin.php?page=' . AdminMenu::PAGE_SLUG);
        $settings_link = '<a href="' . esc_url($url) . '">' . esc_html__('Open PostVault', 'postvault') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    public function db(): Database
    {
        return $this->db;
    }

    public function storage(): Storage
    {
        return $this->storage;
    }

    public function logger(): Logger
    {
        return $this->logger;
    }

    public function diagnostics(): Diagnostics
    {
        return $this->diagnostics;
    }

    public function runner(): JobRunner
    {
        return $this->runner;
    }

    public function dry_run(): DryRun
    {
        return $this->dry_run;
    }

    public function archives(): ArchiveManager
    {
        return $this->archives;
    }

    public function scheduler(): Scheduler
    {
        return $this->scheduler;
    }

    public function license(): LicenseManager
    {
        return $this->license;
    }
}
