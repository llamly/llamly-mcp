<?php

declare(strict_types=1);

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads Llamly's own tables; the result that matters (first agent change) is kept in an option once found.

namespace Llamly\Free\Admin;

use Llamly\Free\Core\Schema;

/**
 * Llamly Free 1.1.2 (LLP-510): the Llamly Pro cards and the review request, inside Llamly's own screens only.
 *
 * - Upgrade card, one component with the layout of the Llamly card of the Powerfolio panel (LLP-510 F3), only while
 *   Llamly Pro is not active, at the top of every Llamly tab (F6). It cannot be dismissed (F5): the small X of the full card
 *   minimizes it to a compact line (llama, title, summary, "Upgrade to PRO"), and the title of that line expands it again.
 *   On Connections it shows once the site has an active connection (access key or app) and follows the state saved per
 *   user (PRO_CARD_COMPACT_META); on the other tabs it always starts compact and expanding it there is not saved
 *   (admin.js). A user who dismissed the card in an earlier build (PRO_CARD_META) sees the compact version.
 * - Review request (Tela D): after the first change an agent made (a committed journal row of an MCP credential).
 *   "Not now" hides it for 14 days, "Don't ask again" for good, both per user. "Leave a review" is a plain link to
 *   WordPress.org, with no incentive.
 *
 * WordPress.org rules: no admin notice, nothing outside Llamly's screens, no external request (the cards are local
 * HTML; every link opens only on click). Everything in Llamly Free stays free: what the cards show comes with Llamly
 * Pro, and Settings has no Llamly Pro rows (F9, guideline 5). The card toggle and the review answers go through admin-post with a nonce;
 * the review answers work without JavaScript, the toggle is sent by admin.js without reloading the page.
 */
final class Promo
{
	public const REVIEW_URL = 'https://wordpress.org/support/plugin/llamly/reviews/#new-post';
	public const REVIEW_SNOOZE = 14 * DAY_IN_SECONDS;

	/** Set by the Dismiss link of earlier 1.1.2 builds: read only, as "compact", and removed by the next toggle. */
	public const PRO_CARD_META = 'llamly_free_pro_card_dismissed';
	/** 'compact' or 'full': the state of the upgrade card chosen with its toggle, per user. */
	public const PRO_CARD_COMPACT_META = 'llamly_free_pro_card_compact';
	public const REVIEW_SNOOZED_META = 'llamly_free_review_snoozed_at';
	public const REVIEW_DISMISSED_META = 'llamly_free_review_dismissed';
	public const FIRST_CHANGE_OPTION = 'llamly_free_first_agent_change';

	private const CARD_ACTION = 'llamly_free_pro_card';
	private const REVIEW_ACTION = 'llamly_free_review';

	public static function registerHooks(): void
	{
		add_action('admin_post_' . self::CARD_ACTION, [self::class, 'handleCardToggle']);
		add_action('admin_post_' . self::REVIEW_ACTION, [self::class, 'handleReview']);
	}

	/** Current time for the review snooze. Tests move it with the llamly_free_promo_now filter. */
	public static function now(): int
	{
		$now = apply_filters('llamly_free_promo_now', time());
		return is_numeric($now) ? (int) $now : time();
	}

	/**
	 * The one helper for the UTM of links that leave the plugin (LLP-510 F6): the Freemius checkout of Llamly > Llamly Pro
	 * (medium admin) and the Llamly Pro link in tool answers (medium mcp-agent). Content is a slug such as pro-page-10-sites
	 * or builder. No site or user data in the URL.
	 */
	public static function url(string $base, string $medium, string $content): string
	{
		return add_query_arg([
			'utm_source' => 'wporg-plugin',
			'utm_medium' => sanitize_key($medium),
			'utm_campaign' => 'llamly-1-1-2',
			'utm_content' => sanitize_key($content),
		], $base);
	}

	/**
	 * For the Llamly admin app: the upgrade card HTML ('' while it is not shown), whether Connections may show it (active
	 * connection), the state saved for this user (compact) and the review request HTML ('' when not shown).
	 */
	public static function cards(): array
	{
		$card = self::card();
		return [
			'card' => $card,
			'connections' => $card !== '' && self::hasActiveConnection(),
			'compact' => self::cardCompact(get_current_user_id()),
			'review' => self::reviewCard(),
		];
	}

	/** True when the user minimized the upgrade card, or dismissed it in an earlier build and has not expanded it since. */
	public static function cardCompact(int $userId): bool
	{
		$state = get_user_meta($userId, self::PRO_CARD_COMPACT_META, true);
		if ($state === 'compact' || $state === 'full') {
			return $state === 'compact';
		}
		return (bool) get_user_meta($userId, self::PRO_CARD_META, true);
	}

	/** Saves the card state for the user; the old dismiss meta goes away, the new state replaces it. */
	public static function setCardCompact(int $userId, bool $compact): bool
	{
		delete_user_meta($userId, self::PRO_CARD_META);
		update_user_meta($userId, self::PRO_CARD_COMPACT_META, $compact ? 'compact' : 'full');
		return self::cardCompact($userId) === $compact;
	}

	private static function canSee(): bool
	{
		return current_user_can('manage_options');
	}

	private static function arrow(): string
	{
		return '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="18" height="18"><path d="M5 12h14M12 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/** The upgrade icon before "Upgrade to PRO" (LLP-510 F6): an arrow up. admin.js has the same markup (UPGRADE_SVG). */
	public static function upgradeIcon(): string
	{
		return '<svg class="ll-upgrade-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="14" height="14"><path d="M12 19V5M5 12l7-7 7 7" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/** The Llamly Pro benefits, shared by the upgrade card and the box of Llamly > Llamly Pro. */
	public static function bullets(): array
	{
		return [
			__('Create or clone complete pages with premium design, fully editable in Elementor and Gutenberg.', 'llamly'),
			__('Manage plugins, users and site settings from your AI, with undo and history.', 'llamly'),
			__('Use the AI subscription you already have. No API keys needed.', 'llamly'),
		];
	}

	/** Bullet list with the green check of the WordPress admin (dashicons-yes-alt), as in the Powerfolio card. */
	public static function bulletList(string $class): string
	{
		$html = '<ul class="' . esc_attr($class) . '">';
		foreach (self::bullets() as $bullet) {
			$html .= '<li><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>' . esc_html($bullet) . '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Where "Upgrade to Llamly Pro" goes: the plans of Llamly > Llamly Pro (fixed prices, Freemius checkout on click). The
	 * SDK pricing page cannot show the prices of an add-on (LLP-510 F3, ai_files/evidence/LLP-510/f3).
	 */
	public static function upgradeUrl(): string
	{
		return ProPage::url() . '#lp-plans';
	}

	public static function arrowIcon(): string
	{
		return self::arrow();
	}

	/**
	 * The upgrade card, same layout as the Llamly card of the Powerfolio panel: llama on the left, eyebrow, title, bullets,
	 * green button, video cover on the right, and a small X (Minimize) at the top right. The video opens in a dialog with
	 * the youtube-nocookie iframe only after a click (admin.js). Both versions are in the HTML: the full card and the
	 * compact line (small llama, title as a button that expands, summary, "Upgrade to PRO"); admin.js shows one of them.
	 * '' while Llamly Pro is active or for a user who cannot manage options.
	 */
	public static function card(): string
	{
		if (!ProPage::available() || !self::canSee()) {
			return '';
		}
		$compact = self::cardCompact(get_current_user_id());
		$title = __('Get the full power of running your site with AI', 'llamly');
		$toggle = esc_url(wp_nonce_url(admin_url('admin-post.php?action=' . self::CARD_ACTION), self::CARD_ACTION));
		$upgrade = esc_url(self::upgradeUrl());
		$html = '<section class="lpc-card' . ($compact ? ' is-compact' : '') . '" data-promo="upgrade" aria-labelledby="lpc-title">';
		$html .= '<div class="lpc-full" id="lpc-full"' . ($compact ? ' hidden' : '') . '>';
		$html .= '<div class="lpc-main">';
		$html .= '<img class="lpc-llama" src="' . esc_url(LLAMLY_FREE_ASSET_URL . 'img/llamly-hero-llama.png') . '" alt="" width="96" height="139">';
		$html .= '<div>';
		$html .= '<p class="lpc-eyebrow">' . esc_html__('Upgrade to Llamly Pro', 'llamly') . '</p>';
		$html .= '<h2 class="lpc-title" id="lpc-title">' . esc_html($title) . '</h2>';
		$html .= self::bulletList('lpc-list');
		$html .= '<p class="lpc-cta"><a class="button lpc-pro-btn" href="' . $upgrade . '">' . esc_html__('Upgrade to Llamly Pro', 'llamly') . self::arrow() . '</a></p></div></div>';
		$video = ProPage::videoUrl();
		if ($video !== '') {
			$caption = __('Llamly Pro demo video', 'llamly');
			// A link to the video until admin.js opens the dialog: nothing loads from YouTube before a click.
			$html .= '<a class="lpc-video" href="' . esc_url($video) . '" target="_blank" rel="noopener" data-video="' . esc_url($video . '?autoplay=1&rel=0') . '" data-title="' . esc_attr($caption) . '" aria-label="' . esc_attr__('Play the Llamly Pro demo video', 'llamly') . '">'
				. '<img src="' . esc_url(LLAMLY_FREE_ASSET_URL . 'img/llamly-video-thumb.jpg') . '" alt="" width="640" height="360" loading="lazy">'
				. '<span class="lpc-play" aria-hidden="true"></span></a>';
		}
		$minimize = __('Minimize', 'llamly');
		$html .= '<button type="button" class="lpc-toggle lpc-minimize" data-lpc-toggle="' . $toggle . '" aria-expanded="true" aria-controls="lpc-full" aria-label="' . esc_attr($minimize) . '" title="' . esc_attr($minimize) . '">'
			. '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="16" height="16"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg></button>';
		$html .= '</div>';
		$html .= '<div class="lpc-compact" data-lpc-line' . ($compact ? '' : ' hidden') . '>';
		$html .= '<img class="lpc-compact__llama" src="' . esc_url(LLAMLY_FREE_ASSET_URL . 'img/llamly-hero-llama.png') . '" alt="" width="28" height="40">';
		$html .= '<div class="lpc-compact__text"><h2 class="lpc-compact__heading"><button type="button" class="lpc-toggle lpc-compact__title" data-lpc-toggle="' . $toggle . '" aria-expanded="false" aria-controls="lpc-full">' . esc_html($title) . '</button></h2>';
		$html .= '<p class="lpc-compact__summary">' . esc_html__('Page builders, site management, restore points and more.', 'llamly') . '</p></div>';
		$html .= '<a class="button lpc-pro-btn" href="' . $upgrade . '">' . self::upgradeIcon() . esc_html__('Upgrade to PRO', 'llamly') . '</a></div>';
		return $html . '</section>';
	}

	/** True when the site has at least one connection that is not revoked (access key or app). */
	public static function hasActiveConnection(): bool
	{
		global $wpdb;
		$tables = Schema::tableNames();
		$hasKey = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE revoked_at IS NULL', $tables['credentials'])) > 0;
		return $hasKey || (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE revoked_at IS NULL', $tables['oauth_grants'])) > 0;
	}

	/**
	 * The first change an agent made on this site: a committed journal row of an MCP credential (access key or app).
	 * Human actions (admin:), reads (no journal row) and failed writes do not count. Kept in an option once found.
	 */
	public static function agentChanged(): bool
	{
		if (get_option(self::FIRST_CHANGE_OPTION)) {
			return true;
		}
		global $wpdb;
		$found = $wpdb->get_var($wpdb->prepare(
			"SELECT created_at FROM %i WHERE status = 'committed' AND (credential_key LIKE %s OR credential_key LIKE %s) ORDER BY created_at ASC LIMIT 1",
			Schema::tableNames()['operations'],
			$wpdb->esc_like('key:') . '%',
			$wpdb->esc_like('oauth:') . '%'
		));
		if (!is_string($found) || $found === '') {
			return false;
		}
		update_option(self::FIRST_CHANGE_OPTION, $found, false);
		return true;
	}

	/** Review request state for a user: 'hidden' (dismissed or snoozed), 'wait' (no agent change yet) or 'show'. */
	public static function reviewState(int $userId, ?int $now = null): string
	{
		if (get_user_meta($userId, self::REVIEW_DISMISSED_META, true)) {
			return 'hidden';
		}
		$snoozed = (int) get_user_meta($userId, self::REVIEW_SNOOZED_META, true);
		if ($snoozed > 0 && ($now ?? self::now()) < $snoozed + self::REVIEW_SNOOZE) {
			return 'hidden';
		}
		return self::agentChanged() ? 'show' : 'wait';
	}

	/** Tela D: review request on Llamly's screens. */
	public static function reviewCard(): string
	{
		if (!self::canSee() || self::reviewState(get_current_user_id()) !== 'show') {
			return '';
		}
		$answer = static fn(string $value): string => wp_nonce_url(admin_url('admin-post.php?action=' . self::REVIEW_ACTION . '&answer=' . $value), self::REVIEW_ACTION);
		$html = '<section class="ll-card lpc lpc--review" data-promo="review" aria-labelledby="lpc-review-title">';
		$html .= '<div class="lpc__body"><h2 class="lpc__title" id="lpc-review-title">' . esc_html__('Your AI just made its first change', 'llamly') . '</h2>';
		$html .= '<p class="lpc__text">' . esc_html__('If Llamly is working well for you, please leave a review on WordPress.org. It helps other WordPress users find the plugin.', 'llamly') . '</p>';
		$html .= '<div class="lpc__actions"><a class="ll-btn ll-btn--primary" href="' . esc_url(self::REVIEW_URL) . '" target="_blank" rel="noopener">' . esc_html__('Leave a review', 'llamly') . '</a>';
		$html .= '<a class="lpc__link" href="' . esc_url($answer('later')) . '">' . esc_html__('Not now', 'llamly') . '</a>';
		$html .= '<a class="lpc__link" href="' . esc_url($answer('never')) . '">' . esc_html__('Don\'t ask again', 'llamly') . '</a></div></div></section>';
		return $html;
	}

	/**
	 * The card toggle (POST state=compact|full, nonce). admin.js sends it with fetch and ajax=1 and gets JSON back; without
	 * ajax it returns to the Llamly screen it came from.
	 */
	public static function handleCardToggle(): void
	{
		if (!self::canSee()) {
			wp_die(esc_html__('You do not have permission to change this card.', 'llamly'), '', ['response' => 403]);
		}
		check_admin_referer(self::CARD_ACTION);
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked right above.
		$state = isset($_POST['state']) ? sanitize_key(wp_unslash($_POST['state'])) : '';
		$ajax = isset($_POST['ajax']);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ($state !== 'compact' && $state !== 'full') {
			if ($ajax) {
				wp_send_json_error(['code' => 'bad_state'], 400);
			}
			self::back('');
		}
		self::setCardCompact(get_current_user_id(), $state === 'compact');
		if ($ajax) {
			wp_send_json_success(['compact' => self::cardCompact(get_current_user_id())]);
		}
		self::back('');
	}

	public static function handleReview(): void
	{
		if (!self::canSee()) {
			wp_die(esc_html__('You do not have permission to dismiss this notice.', 'llamly'), '', ['response' => 403]);
		}
		check_admin_referer(self::REVIEW_ACTION);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked right above.
		$answer = isset($_GET['answer']) ? sanitize_key(wp_unslash($_GET['answer'])) : '';
		self::answerReview(get_current_user_id(), $answer);
		self::back('');
	}

	/** later: hide for 14 days. never: hide for good. Anything else changes nothing. */
	public static function answerReview(int $userId, string $answer): bool
	{
		if ($answer === 'later') {
			return (bool) update_user_meta($userId, self::REVIEW_SNOOZED_META, self::now());
		}
		if ($answer === 'never') {
			return (bool) update_user_meta($userId, self::REVIEW_DISMISSED_META, self::now());
		}
		return false;
	}

	/** Back to the Llamly screen the click came from (the referer), or to the given Llamly tab. */
	private static function back(string $tab): void
	{
		$fallback = admin_url('admin.php?page=llamly' . ($tab !== '' ? '&tab=' . $tab : ''));
		$referer = wp_get_referer();
		$target = is_string($referer) && str_contains($referer, 'page=llamly') ? $referer : $fallback;
		wp_safe_redirect($target, 303);
		exit;
	}
}
