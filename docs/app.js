(function () {
  'use strict';

  var screenshots = {
    dashboard: {
      src: 'assets/screenshots/dashboard.png',
      path: 'wp-admin/admin.php?page=postvault&tab=dashboard',
      caption: 'داشبورد اصلی پُست‌والت: وضعیت آرشیوها، فضای مصرفی و بررسی سلامت محیط سرور (PHP، ZipArchive، DOM، mbstring و دسترسی نوشتن).'
    },
    export: {
      src: 'assets/screenshots/export.png',
      path: 'wp-admin/admin.php?page=postvault&tab=export',
      caption: 'پیکربندی خروجی جدید: انتخاب پست‌تایپ‌ها، فیلترها، لایه‌های داده، بازنویسی آدرس تصاویر، پیش‌نمایش Dry-Run و صف دسته‌ای.'
    },
    archives: {
      src: 'assets/screenshots/archives.png',
      path: 'wp-admin/admin.php?page=postvault&tab=archives',
      caption: 'مدیریت آرشیو بکاپ‌ها: دانلود امن، بررسی مجدد هش SHA-256، مشاهده گزارش و خروجی CSV تصاویر مفقود.'
    },
    schedules: {
      src: 'assets/screenshots/schedules.png',
      path: 'wp-admin/admin.php?page=postvault&tab=schedules',
      caption: 'زمان‌بندی خودکار WP-Cron با سیاست نگهداری آخرین N آرشیو، حداکثر عمر به روز و اعلان ایمیلی.'
    },
    importer: {
      src: 'assets/screenshots/importer.png',
      path: 'wp-admin/admin.php?page=postvault&tab=importer',
      caption: 'کیت مستقل ایمپورت PHP همراه با راهنمای سریع CLI و نمونه نگاشت مستقیم به جدول‌های دیتابیس اختصاصی.'
    },
    settings: {
      src: 'assets/screenshots/settings.png',
      path: 'wp-admin/admin.php?page=postvault&tab=settings',
      caption: 'تنظیمات عمومی، سوییچ زبان فارسی/انگلیسی، تاریخ شمسی، پاک‌سازی فایل‌های موقت و لایه ماژولار لایسنس راستچین و ژاکت.'
    }
  };

  var bundleSamples = {
    'manifest.json': {
      desc: 'مشخصات خروجی و هش SHA-256 تمام فایل‌ها برای اعتبارسنجی پیش از ایمپورت',
      code: '{\n  "format": "postvault-package",\n  "schema_version": "1.0.0",\n  "plugin_version": "1.0.0",\n  "checksum_algo": "sha256",\n  "summary": {\n    "posts_count": 4,\n    "media_copied": 3,\n    "media_deduped": 1,\n    "media_missing": 1,\n    "formats": ["json", "sql", "csv", "html", "markdown", "wxr"]\n  },\n  "files": {\n    "json/posts.json": { "size": 14820, "sha256": "9c4f...e21b" },\n    "sql/data.sql": { "size": 12610, "sha256": "7a1d...0f84" },\n    "media/2026/12/pv-featured-article-1.png": { "size": 2502, "sha256": "3b98...c412" }\n  }\n}'
    },
    'json/posts.json': {
      desc: 'ساختار نرمال‌شده هر مقاله همراه با محتوای بازنویسی‌شده، تصویر شاخص، دیدگاه و سئو',
      code: '{\n  "id": 4,\n  "post_type": "post",\n  "status": "publish",\n  "slug": "wordpress-to-custom-php",\n  "title": "راهنمای کامل انتقال مقالات وردپرس به PHP اختصاصی",\n  "content_rewritten": "<h2>شروع مهاجرت</h2><img src=\\"/assets/blog-media/2026/12/pv-inline-content-1.png\\">",\n  "date_gmt": "2026-12-27 12:40:22",\n  "date_jalali": "1405/10/06 - 16:10",\n  "featured_image": {\n    "rewritten_url": "/assets/blog-media/2026/12/pv-featured-article-1.png",\n    "status": "copied",\n    "width": 640,\n    "height": 360\n  },\n  "seo": {\n    "source": "yoast",\n    "title": "عنوان سئو یواست - مهاجرت وردپرس",\n    "description": "توضیحات متای یواست برای مقاله اول"\n  },\n  "comments_count": 2\n}'
    },
    'json/media_map.json': {
      desc: 'نگاشت کامل لینک اصلی به مسیر نهایی داخل آرشیو، وضعیت کپی یا حذف تکراری و مقالات ارجاع‌دهنده',
      code: '[\n  {\n    "source_url": "https://old.example/wp-content/uploads/2026/12/pv-shared-duplicate.png",\n    "archive_rel_path": "media/2026/12/pv-shared-duplicate.png",\n    "rewritten_url": "/assets/blog-media/2026/12/pv-shared-duplicate.png",\n    "status": "copied",\n    "sha256": "8e11...a920",\n    "roles": ["background", "gallery"]\n  },\n  {\n    "source_url": "https://old.example/wp-content/uploads/2026/12/pv-shared-duplicate-copy.png",\n    "archive_rel_path": "media/2026/12/pv-shared-duplicate.png",\n    "rewritten_url": "/assets/blog-media/2026/12/pv-shared-duplicate.png",\n    "status": "deduped",\n    "sha256": "8e11...a920",\n    "roles": ["content"]\n  }\n]'
    },
    'sql/schema.sql': {
      desc: 'اسکیمای آماده MySQL/MariaDB با یونیکد utf8mb4_unicode_ci و ایندکس‌های استاندارد',
      code: 'CREATE TABLE IF NOT EXISTS `pv_posts` (\n  `id` BIGINT UNSIGNED NOT NULL,\n  `post_type` VARCHAR(40) NOT NULL DEFAULT \'post\',\n  `status` VARCHAR(20) NOT NULL DEFAULT \'publish\',\n  `slug` VARCHAR(200) NOT NULL,\n  `title` VARCHAR(500) NOT NULL,\n  `content_html` LONGTEXT NOT NULL,\n  `content_markdown` LONGTEXT NULL,\n  `featured_image_url` VARCHAR(500) NOT NULL DEFAULT \'\',\n  `seo_json` LONGTEXT NULL,\n  `published_at_gmt` DATETIME NULL,\n  `published_jalali` VARCHAR(40) NOT NULL DEFAULT \'\',\n  PRIMARY KEY (`id`),\n  KEY `idx_type_status` (`post_type`, `status`),\n  KEY `idx_slug` (`slug`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;'
    },
    'markdown/post.md': {
      desc: 'خروجی مارک‌داون تمیز همراه با YAML Frontmatter',
      code: '---\nid: 4\npost_type: "post"\nstatus: "publish"\ntitle: "راهنمای کامل انتقال مقالات وردپرس به PHP اختصاصی"\nslug: "wordpress-to-custom-php"\ndate_jalali: "1405/10/06 - 16:10"\nfeatured_image: "/assets/blog-media/2026/12/pv-featured-article-1.png"\ncategories: ["مهاجرت وردپرس"]\ntags: ["PHP اختصاصی"]\n---\n\n## شروع مهاجرت\n\nدر این آموزش تمام تصاویر استخراج می\u200cشوند:\n\n![نمودار](/assets/blog-media/2026/12/pv-inline-content-1.png)\n*نمودار انتقال*'
    }
  };

  var codeSnippets = {
    cli: 'php importer/import-cli.php \\\n  --source=postvault-backup.zip \\\n  --db-dsn="mysql:host=127.0.0.1;dbname=my_custom_site;charset=utf8mb4" \\\n  --db-user=root \\\n  --db-pass="" \\\n  --media-dest=/var/www/my_site/public/media \\\n  --media-url="https://mysite.com/media/"',
    pdo: '<?php\nrequire_once __DIR__ . \'/importer/PostVaultImporter.php\';\n\n$importer = new PostVaultImporter(__DIR__ . \'/postvault-backup.zip\');\n$check = $importer->verifyIntegrity();\nif (!$check[\'ok\']) {\n    throw new RuntimeException(\'Archive integrity check failed.\');\n}\n\n$importer->copyMediaTo(\'/var/www/my_site/public/uploads/blog\');\n$oldBase = $importer->getManifest()[\'options\'][\'rewrite_media_base\'] ?? \'/media/\';\n\n$importer->eachPost(function (array $post) use ($pdo, $oldBase): void {\n    $html = PostVaultImporter::rewriteMediaBase(\n        $post[\'content_rewritten\'],\n        $oldBase,\n        \'/uploads/blog/\'\n    );\n\n    $stmt = $pdo->prepare(\n        \'INSERT INTO articles (title, slug, body_html, cover_url, seo_title, published_at)\n         VALUES (?, ?, ?, ?, ?, ?)\'\n    );\n    $stmt->execute([\n        $post[\'title\'],\n        $post[\'slug\'],\n        $html,\n        $post[\'featured_image\'][\'rewritten_url\'] ?? null,\n        $post[\'seo\'][\'title\'] ?? \'\',\n        $post[\'date_gmt\'],\n    ]);\n});',
    verify: '<?php\nrequire_once __DIR__ . \'/importer/PostVaultImporter.php\';\n\n$importer = new PostVaultImporter(__DIR__ . \'/postvault-backup.zip\');\n$result = $importer->verifyIntegrity();\n\necho "Verified files: " . $result[\'verified\'] . "\\n";\necho "Missing files:  " . count($result[\'missing\']) . "\\n";\necho "Mismatched:     " . count($result[\'mismatched\']) . "\\n";\n\n// Copy media without overwriting existing files\n$media = $importer->copyMediaTo(__DIR__ . \'/public/media\', false);\necho "Media copied:   " . $media[\'copied\'] . "\\n";'
  };

  // Screenshot tabs
  var shotTabs = document.querySelectorAll('.shot-tab');
  var shotImg = document.getElementById('shot-img');
  var shotPath = document.getElementById('shot-path');
  var shotCaption = document.getElementById('shot-caption');

  shotTabs.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var key = btn.dataset.shot;
      var item = screenshots[key];
      if (!item) return;
      shotTabs.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
      shotImg.src = item.src;
      shotImg.alt = item.caption;
      shotPath.textContent = item.path;
      shotCaption.textContent = item.caption;
    });
  });

  // Archive explorer
  var treeBtns = document.querySelectorAll('.tree-btn');
  var paneFile = document.getElementById('pane-file');
  var paneDesc = document.getElementById('pane-desc');
  var paneCode = document.getElementById('pane-code');

  treeBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var key = btn.dataset.file;
      var item = bundleSamples[key];
      if (!item) return;
      treeBtns.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
      paneFile.textContent = key;
      paneDesc.textContent = item.desc;
      paneCode.textContent = item.code;
    });
  });

  // Code tabs
  var codeTabs = document.querySelectorAll('.code-tab');
  var codeViewer = document.getElementById('code-viewer');
  var copyBtn = document.getElementById('copy-code-btn');

  codeTabs.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var key = btn.dataset.code;
      if (!codeSnippets[key]) return;
      codeTabs.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
      codeViewer.textContent = codeSnippets[key];
    });
  });

  if (copyBtn) {
    copyBtn.addEventListener('click', function () {
      var text = codeViewer.textContent || '';
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
          var prev = copyBtn.textContent;
          copyBtn.textContent = 'کپی شد';
          setTimeout(function () { copyBtn.textContent = prev; }, 1600);
        });
      }
    });
  }
})();
