<?php

declare(strict_types=1);

namespace Llamly\Free\Admin;

use Llamly\Free\Freemius\Sdk;

/**
 * Llamly > Llamly Pro while Llamly Pro is not active (LLP-462): what Llamly Pro is, its plans and a link to the
 * Freemius checkout. Llamly Pro registers its own Llamly > Llamly Pro page when it is active, so this one goes away.
 *
 * WordPress.org rules this page keeps:
 * - It is a page inside Llamly's own menu (guideline 5). No admin notice, no banner, no redirect (guideline 11).
 * - Nothing is sent when the page opens: the prices are fixed in the code (PLANS, decision 4.44) and every image is
 *   local. The browser leaves the site only on a click: a Buy button (Freemius checkout, new tab, no site or user data
 *   in the URL) or the demo video.
 * - LLP-510 F7 (design of 2026-12-04, Workspace Local/LLP-510/design-pro-page): one sheet. The hero (llama, eyebrow,
 *   the H1, the paragraph, the bullets with the green button, the lowest price per month (billed annually) and the
 *   guarantee, the video at the side), then the plans band right under it (#lp-plans, where every "Upgrade to Llamly Pro" lands) with the
 *   guarantee and the checkout note, "Every plan includes" with the Llamly Pro modules, the FAQ and a dark green
 *   closing. The demo video is a local cover: the youtube-nocookie iframe loads only on click (pro.js).
 */
final class ProPage
{
	public const SLUG = 'llamly-get-pro';
	private const PARENT = 'llamly';
	private const CHECKOUT = 'https://checkout.freemius.com/plugin/%s/plan/%s/licenses/%s/';

	/**
	 * The Llamly Pro plans, the one place with the prices (decision 4.44, grid of 2026-12-04: 3, 10 and 50 sites for
	 * $59, $99 and $249 a year): plan 78867 of the add-on, yearly only, by number of sites. Shown as they are, without
	 * asking Freemius (LLP-510 F4). The page shows the yearly price divided by 12 per month, billed annually (F8).
	 *
	 * @var list<array{plan:string,licenses:int,annual:int}>
	 */
	public const PLANS = [
		['plan' => '78867', 'licenses' => 3, 'annual' => 59],
		['plan' => '78867', 'licenses' => 10, 'annual' => 99],
		['plan' => '78867', 'licenses' => 50, 'annual' => 249],
	];

	/** Index in PLANS of the card shown highlighted (the middle one, 10 sites). */
	private const FEATURED = 1;

	private static string $hook = '';

	public static function registerHooks(): void
	{
		// Same priority as Llamly Pro's own page: after Llamly's menu, before the Freemius SDK prepares its pages.
		add_action('admin_menu', [self::class, 'menu'], 20);
		add_action('admin_enqueue_scripts', [self::class, 'enqueueAssets']);
	}

	/** True while Llamly Pro is not active: then this page exists and the Plugins row links to it. */
	public static function available(): bool
	{
		return !defined('LLAMLY_PRO_VERSION');
	}

	public static function url(): string
	{
		return admin_url('admin.php?page=' . self::SLUG);
	}

	public static function menu(): void
	{
		if (!self::available() || empty($GLOBALS['admin_page_hooks'][self::PARENT])) {
			return;
		}
		$hook = add_submenu_page(
			self::PARENT,
			__('Llamly Pro', 'llamly'),
			self::menuTitle(),
			'manage_options',
			self::SLUG,
			[self::class, 'render']
		);
		if (is_string($hook) && $hook !== '') {
			self::$hook = $hook;
		}
	}

	/**
	 * The menu item (LLP-510 F5): "Upgrade" with a PRO badge, in the green of the Freemius upgrade item
	 * (.fs-submenu-item.pricing.upgrade-mode, #adff2f). Inline styles, so no stylesheet loads on other admin screens.
	 * The page title stays "Llamly Pro".
	 */
	public static function menuTitle(): string
	{
		return '<span class="llamly-upgrade-menu" style="color:#adff2f">' . esc_html__('Upgrade', 'llamly')
			. ' <span class="llamly-upgrade-menu__pro" style="display:inline-block;margin-left:4px;padding:0 5px;border-radius:3px;background:#adff2f;color:#1d2327;font-size:10px;font-weight:600;line-height:17px;vertical-align:1px">'
			. esc_html_x('PRO', 'menu badge', 'llamly') . '</span></span>';
	}

	public static function enqueueAssets(string $hook): void
	{
		if (self::$hook === '' || $hook !== self::$hook || !current_user_can('manage_options')) {
			return;
		}
		$version = defined('LLAMLY_FREE_VERSION') ? LLAMLY_FREE_VERSION : '1.1.2';
		// F7: the page has its own styles (pro.css); admin-app.css only for the edge-to-edge wrap of every Llamly screen.
		foreach (['admin-app', 'pro'] as $style) {
			wp_enqueue_style('llamly-free-' . $style, LLAMLY_FREE_ASSET_URL . 'css/' . $style . '.css', [], $version);
		}
		if (self::videoUrl() !== '') {
			wp_enqueue_script('llamly-free-pro', LLAMLY_FREE_ASSET_URL . 'js/pro.js', [], $version, true);
		}
	}

	/**
	 * Freemius checkout of Llamly Pro for that plan and number of sites, or '' when an id is not valid. UTM (LLP-510 F6):
	 * medium admin, content pro-page-3-sites, pro-page-10-sites or pro-page-50-sites.
	 */
	public static function checkoutUrl(string $planId, int $licenses): string
	{
		$addonId = self::addonId();
		if ($addonId === '' || !preg_match('/^[1-9]\d{0,11}$/', $planId) || $licenses < 1) {
			return '';
		}
		$content = 'pro-page-' . $licenses . ($licenses === 1 ? '-site' : '-sites');
		return Promo::url(sprintf(self::CHECKOUT, $addonId, $planId, (string) $licenses), 'admin', $content);
	}

	private static function addonId(): string
	{
		return Sdk::config()->proAddonId();
	}

	/** Llamly Pro is installed (any folder with its main file) but not active. */
	private static function proInstalled(): bool
	{
		return \Llamly\Free\Pro\ProFeatures::state() === 'inactive';
	}

	/** The demo video of Llamly Pro (LLP-510). Its iframe loads only after a click; the cover is a local image. */
	public const VIDEO_ID = '4n19zteNrhk';
	private const VIDEO_EMBED = 'https://www.youtube-nocookie.com/embed/%s';

	public static function videoUrl(): string
	{
		return preg_match('/^[A-Za-z0-9_-]{11}$/', self::VIDEO_ID) ? sprintf(self::VIDEO_EMBED, self::VIDEO_ID) : '';
	}

	public static function render(): void
	{
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('You do not have permission to access Llamly.', 'llamly'));
		}
		echo '<div class="wrap llamly-admin-wrap llamly-pro-wrap">';
		// Admin notices of other plugins go here, above the sheet, not inside the hero.
		echo '<hr class="wp-header-end">';
		if (self::proInstalled()) {
			echo '<div class="lp-callout" role="status"><strong>' . esc_html__('Llamly Pro is installed but not active.', 'llamly') . '</strong>';
			echo '<a href="' . esc_url(admin_url('plugins.php')) . '">' . esc_html__('Activate it on the Plugins screen', 'llamly') . '</a></div>';
		}
		echo '<div class="lp-sheet">';
		self::renderHero();
		self::renderPlans();
		self::renderIncludes();
		self::renderFaq();
		self::renderFinalCta();
		echo '</div></div>';
	}

	/** Price as the page shows it: $59, $4.92. */
	private static function price(float $amount): string
	{
		return '$' . number_format_i18n($amount, floor($amount) === $amount ? 0 : 2);
	}

	/**
	 * Price per month of a yearly price, as the page shows it (F8): the yearly price divided by 12 (and by the number of
	 * sites for the price per site), rounded to the cent.
	 */
	public static function monthly(int $annual, int $sites = 1): string
	{
		return self::price(round($annual / 12 / max(1, $sites), 2));
	}

	/** The lowest monthly price in PLANS, for the "From .../mo, billed annually" line of the hero (computed, never written in the text). */
	public static function fromPrice(): string
	{
		return self::monthly((int) min(array_column(self::PLANS, 'annual')));
	}

	/** Inline SVG icons of the page (no file, no request). */
	private static function icon(string $name, int $size): string
	{
		$paths = [
			'check' => ['0 0 20 20', '<path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm-.9 11.6-3.3-3.3 1.3-1.3 2 2 4.1-4.6 1.4 1.2-5.5 6Z"/>'],
			'arrow' => ['0 0 24 24', '<path d="M5 12h14M12 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>'],
			'info' => ['0 0 20 20', '<path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm1 12H9V9h2v5Zm0-7H9V5h2v2Z"/>'],
			'builder' => ['0 0 24 24', '<g fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="4" width="17" height="16" rx="2.5"/><path d="M3.5 9.5h17M9.5 9.5V20"/></g>'],
			'admin' => ['0 0 24 24', '<g fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h9M17 7h3M4 12h3M11 12h9M4 17h11M19 17h1"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="17" r="2"/></g>'],
			'restore' => ['0 0 24 24', '<g fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12a8 8 0 1 0 2.6-5.9"/><path d="M4 4.5v4h4"/><path d="M12 8v4.3l2.8 1.7"/></g>'],
			'plug' => ['0 0 24 24', '<g fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3.5v4M15 3.5v4"/><path d="M6.5 7.5h11v3.5a5.5 5.5 0 0 1-11 0V7.5Z"/><path d="M12 16.5v4"/></g>'],
		];
		[$box, $inner] = $paths[$name];
		return '<svg class="lp-ico" width="' . $size . '" height="' . $size . '" viewBox="' . $box . '" aria-hidden="true" focusable="false">' . $inner . '</svg>';
	}

	/** The green button back to the plans (hero and closing). */
	private static function plansButton(): string
	{
		return '<a class="lp-btn" href="#lp-plans">' . esc_html__('Upgrade to Llamly Pro', 'llamly') . self::icon('arrow', 18) . '</a>';
	}

	/**
	 * 1 · Hero: the title of the page, then the benefits with the button at the left and the video at the right. The video
	 * is a local cover until a click (pro.js swaps it for the youtube-nocookie iframe).
	 */
	private static function renderHero(): void
	{
		$video = self::videoUrl();
		echo '<section class="lp-hero" aria-labelledby="lp-title">';
		echo '<div class="lp-hero__head">';
		// Same layers as the upgrade card: glow, round wp-admin disc with a dark overlay, llama cutout on top.
		echo '<div class="lp-hero__art" aria-hidden="true">';
		echo '<span class="lp-hero__disc" style="background-image:url(' . esc_url(LLAMLY_FREE_ASSET_URL . 'img/llamly-hero-wpadmin.jpg') . ');"></span>';
		echo '<img class="lp-hero__llama" src="' . esc_url(LLAMLY_FREE_ASSET_URL . 'img/llamly-free-hero-llama.png') . '" alt="" width="72" height="80">';
		echo '</div>';
		echo '<p class="lp-eyebrow">' . esc_html__('Llamly Pro', 'llamly') . '</p>';
		echo '<h1 class="lp-hero__title" id="lp-title">' . esc_html__('Get the full power of running your site with AI', 'llamly') . '</h1>';
		echo '<p class="lp-hero__sub">' . esc_html__('Ask your AI for a complete page, and Llamly Pro builds it in Elementor or Gutenberg. Every section stays fully editable, widget by widget or block by block.', 'llamly') . '</p>';
		echo '</div>';
		echo '<div class="lp-hero__body' . ($video === '' ? ' lp-hero__body--solo' : '') . '"><div class="lp-hero__text">';
		echo '<ul class="lp-checks">';
		foreach (Promo::bullets() as $bullet) {
			echo '<li>' . self::icon('check', 20) . esc_html($bullet) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		}
		echo '</ul>';
		echo '<div class="lp-hero__cta">' . self::plansButton(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building.
		/* translators: %s: lowest price per month of a yearly plan, for example $4.92. */
		echo '<p class="lp-hero__from"><strong>' . esc_html(sprintf(__('From %s/mo, billed annually', 'llamly'), self::fromPrice())) . '</strong>' . esc_html__('7-day money-back guarantee', 'llamly') . '</p>';
		echo '</div>';
		echo '<p class="lp-hero__works">' . esc_html__('Works with Claude, ChatGPT, Codex, Gemini, Cursor and OpenCode.', 'llamly') . '</p>';
		echo '</div>';
		if ($video !== '') {
			$caption = __('Llamly Pro demo video', 'llamly');
			// A link to the video until the script swaps it for the iframe on click: nothing loads from YouTube before that.
			echo '<div class="lp-video" data-lp-video="' . esc_url($video . '?autoplay=1&rel=0') . '" data-lp-title="' . esc_attr($caption) . '">';
			echo '<a class="lp-video__cover" href="' . esc_url($video) . '" target="_blank" rel="noopener" aria-label="' . esc_attr($caption) . '">';
			echo '<img src="' . esc_url(LLAMLY_FREE_ASSET_URL . 'img/llamly-video-thumb.jpg') . '" alt="" width="640" height="360">';
			echo '<span class="lp-video__play" aria-hidden="true"></span></a></div>';
		}
		echo '</div></section>';
	}

	/**
	 * 2 · Plans: a band of the same sheet, right under the hero (#lp-plans, where the upgrade card of the other screens
	 * lands). Short cards (sites, price per month, price per site per month, "Billed annually" with the yearly total, Buy), the guarantee next to the Buy buttons and where
	 * the checkout opens. Prices come from PLANS; without a checkout URL the Buy button is not rendered.
	 */
	private static function renderPlans(): void
	{
		echo '<section class="lp-band" id="lp-plans" aria-labelledby="lp-plans-title">';
		echo '<header class="lp-sec-head">';
		echo '<h2 class="lp-sec-title" id="lp-plans-title">' . esc_html__('Choose your Llamly Pro plan', 'llamly') . '</h2>';
		echo '<p class="lp-sec-desc">' . esc_html__('A yearly license for a number of sites. Freemius sells Llamly Pro and handles payment and licenses.', 'llamly') . '</p>';
		echo '</header>';
		echo '<ul class="lp-plans">';
		foreach (self::PLANS as $index => $plan) {
			$featured = $index === self::FEATURED;
			$checkout = self::checkoutUrl($plan['plan'], $plan['licenses']);
			/* translators: %d: number of sites the license covers. */
			$sites = sprintf(_n('%d site', '%d sites', $plan['licenses'], 'llamly'), $plan['licenses']);
			echo '<li class="lp-price' . ($featured ? ' lp-price--featured' : '') . '" data-licenses="' . esc_attr((string) $plan['licenses']) . '">';
			echo '<h3 class="lp-price__sites">' . esc_html($sites) . '</h3>';
			/* translators: Short for "per month", after a price such as $4.92. */
			echo '<p class="lp-price__amount"><strong>' . esc_html(self::monthly($plan['annual'])) . '<span>' . esc_html__('/ mo', 'llamly') . '</span></strong></p>';
			/* translators: %s: price per site per month, for example $0.83. */
			echo '<p class="lp-price__per-site">' . esc_html(sprintf(__('%s per site / mo', 'llamly'), self::monthly($plan['annual'], $plan['licenses']))) . '</p>';
			$billed = '<strong>' . esc_html__('Billed annually', 'llamly') . '</strong>';
			/* translators: 1: "Billed annually" in bold, 2: yearly price of the plan, for example $59. */
			echo '<p class="lp-price__billed">' . sprintf(esc_html__('%1$s, %2$s per year', 'llamly'), $billed, esc_html(self::price((float) $plan['annual']))) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building.
			if ($checkout !== '') {
				/* translators: %s: number of sites, for example "10 sites". */
				$label = sprintf(__('Buy Llamly Pro for %s (opens Freemius checkout in a new tab)', 'llamly'), $sites);
				echo '<a class="lp-btn lp-price__buy" href="' . esc_url($checkout) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr($label) . '">' . esc_html__('Buy', 'llamly');
				echo self::icon('arrow', 18) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
			}
			echo '</li>';
		}
		echo '</ul>';
		self::renderGuarantee();
		echo '<p class="lp-note">' . self::icon('info', 16) . esc_html__('The checkout opens on freemius.com in a new tab. After the purchase, Freemius sends you the Llamly Pro download and license key by email.', 'llamly') . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		echo '</section>';
	}

	/** The guarantee block, next to the Buy buttons. Decision of 2026-12-02 (LLP-510 F4, adendo 2): 7 days, no other term. Since
	 * 2026-12-05 (Diego, LLP-510 F10) the text follows the Flexible refund policy set in Freemius: a full refund within 7 days
	 * of the purchase, for any reason, no questions asked. */
	private static function renderGuarantee(): void
	{
		echo '<div class="lp-guarantee" role="group" aria-labelledby="lp-guarantee-title">';
		echo '<span class="lp-guarantee__badge" aria-hidden="true"><strong>7</strong><span>' . esc_html__('days', 'llamly') . '</span></span>';
		echo '<div><h2 class="lp-guarantee__title" id="lp-guarantee-title">' . esc_html__('7-day money-back guarantee', 'llamly') . '</h2>';
		echo '<p>' . esc_html__('Not happy with Llamly Pro, or it does not work for you? Ask for a refund within 7 days of your purchase and we will refund you in full, no questions asked.', 'llamly') . '</p></div>';
		echo '</div>';
	}

	/** 3 · Every plan includes: the Llamly Pro modules, shown once (the three plans are the same plan 78867). */
	private static function renderIncludes(): void
	{
		$modules = [
			['builder', __('Llamly Builder', 'llamly'), __('Native pages in Elementor (V3 and V4) and Gutenberg.', 'llamly')],
			['admin', __('Site admin', 'llamly'), __('Users, site settings, CSS, the PHP error log and Site Health.', 'llamly')],
			['restore', __('Restore points', 'llamly'), __('A restore point before risky changes.', 'llamly')],
			['plug', __('Plugin abilities', 'llamly'), __('Your agent uses the abilities of other plugins.', 'llamly')],
		];
		echo '<section class="lp-includes" aria-labelledby="lp-includes-title">';
		echo '<header class="lp-sec-head"><h2 class="lp-sec-title" id="lp-includes-title">' . esc_html__('Every plan includes', 'llamly') . '</h2>';
		echo '<p class="lp-sec-desc">' . esc_html__('Extra modules for your agent.', 'llamly') . '</p></header>';
		echo '<ul class="lp-modules">';
		foreach ($modules as [$icon, $title, $text]) {
			echo '<li class="lp-module"><span class="lp-module__icon" aria-hidden="true">' . self::icon($icon, 22) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
			echo '<h3>' . esc_html($title) . '</h3><p>' . esc_html($text) . '</p></li>';
		}
		echo '</ul></section>';
	}

	/** 5 · Closing: back to the plans, with the llama of the upgrade card. */
	private static function renderFinalCta(): void
	{
		echo '<section class="lp-final" aria-labelledby="lp-final-title">';
		echo '<img class="lp-final__llama" src="' . esc_url(LLAMLY_FREE_ASSET_URL . 'img/llamly-hero-llama.png') . '" alt="" width="132" height="190">';
		echo '<h2 class="lp-final__title" id="lp-final-title">' . esc_html__('Days of work, now done in minutes.', 'llamly') . '</h2>';
		echo '<p>' . self::plansButton() . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building.
		echo '<p class="lp-final__note">' . esc_html__('7-day money-back guarantee', 'llamly') . '</p>';
		echo '</section>';
	}

	/**
	 * 4 · Frequently asked questions, only with answers that the readme or the project decisions already state. F7: no text
	 * calls Llamly Pro a separate add-on (decision of Diego, 2026-12-04).
	 */
	private static function renderFaq(): void
	{
		$faq = [
			[__('Do I need Llamly Pro to use Llamly?', 'llamly'), __('No. Everything in Llamly Free stays free and works without Llamly Pro. Llamly Pro adds extra modules for your agent.', 'llamly')],
			[__('What does Llamly Pro add?', 'llamly'), __('Extra modules for your agent. The first one, Llamly Builder, builds pages in Elementor and in the block editor.', 'llamly')],
			[__('How is Llamly Pro billed?', 'llamly'), __('Once a year, by number of sites: 3, 10 or 50 sites. Prices are shown per month and billed annually. There is no monthly or lifetime plan.', 'llamly')],
			[__('Who handles payment and licenses?', 'llamly'), __('Freemius sells Llamly Pro and handles payment and licenses. The checkout opens on freemius.com in a new tab.', 'llamly')],
			[__('Can I get a refund?', 'llamly'), __('Yes. Llamly Pro has a 7-day money-back guarantee: ask within 7 days of your purchase and we will refund you in full, no questions asked.', 'llamly')],
			[__('Do I need an API key from OpenAI or Anthropic?', 'llamly'), __('No. Llamly does not call any AI model. You use the AI app you already have, on its own plan, and that app connects to your site.', 'llamly')],
		];
		echo '<section class="lp-faq" aria-labelledby="lp-faq-title">';
		echo '<header class="lp-sec-head"><h2 class="lp-sec-title" id="lp-faq-title">' . esc_html__('Frequently asked questions', 'llamly') . '</h2></header>';
		echo '<div class="lp-faq__grid">';
		foreach ($faq as [$question, $answer]) {
			echo '<div class="lp-faq__item"><h3>' . esc_html($question) . '</h3><p>' . esc_html($answer) . '</p></div>';
		}
		echo '</div></section>';
	}
}
