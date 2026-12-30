<?php
namespace Test;

/**
 * Whole rows for the core tables a Cest seeds through haveInDatabase(), so a test names only the columns it is about.
 */
final class Rows
{
	/**
	 * @param array $columns the columns this book or chapter is about
	 * @return array an e107_page_chapters row, every other column empty or at its default
	 */
	public static function chapter(array $columns)
	{
		return array_merge(array(
			'chapter_parent'           => 0,
			'chapter_name'             => '',
			'chapter_sef'              => '',
			'chapter_meta_description' => '',
			'chapter_meta_keywords'    => '',
			'chapter_manager'          => 254,
			'chapter_icon'             => '',
			'chapter_image'            => '',
			'chapter_order'            => 0,
			'chapter_template'         => '',
			'chapter_visibility'       => 0,
			'chapter_fields'           => '',
		), $columns);
	}

	/**
	 * @param array $columns the columns this banner is about
	 * @return array an e107_banner row, every other column empty or at its default
	 */
	public static function banner(array $columns)
	{
		return array_merge(array(
			'banner_clientname'     => '',
			'banner_clientlogin'    => '',
			'banner_clientpassword' => '',
			'banner_image'          => '',
			'banner_clickurl'       => '',
			'banner_impurchased'    => 0,
			'banner_startdate'      => 0,
			'banner_enddate'        => 0,
			'banner_active'         => 0,
			'banner_clicks'         => 0,
			'banner_impressions'    => 0,
			'banner_ip'             => '',
			'banner_tooltip'        => '',
			'banner_description'    => '',
			'banner_campaign'       => '',
			'banner_keywords'       => '',
		), $columns);
	}

	/**
	 * @param array $columns the columns this comment is about
	 * @return array an e107_comments row, every other column at its default
	 */
	public static function comment(array $columns)
	{
		return array_merge(array(
			'comment_pid'          => 0,
			'comment_item_id'      => 0,
			'comment_subject'      => '',
			'comment_author_id'    => 0,
			'comment_author_name'  => '',
			'comment_author_email' => '',
			'comment_datestamp'    => 0,
			'comment_comment'      => '',
			'comment_blocked'      => 0,
			'comment_ip'           => '',
			'comment_type'         => '0',
			'comment_lock'         => 0,
			'comment_share'        => 0,
		), $columns);
	}

	/**
	 * @param array $columns the columns this download is about
	 * @return array an e107_download row, every other column empty or at its default
	 */
	public static function download(array $columns)
	{
		return array_merge(array(
			'download_name'           => '',
			'download_url'            => 'fixture.txt',
			'download_sef'            => '',
			'download_author'         => 'fixture',
			'download_author_email'   => 'fixture@example.com',
			'download_author_website' => '',
			'download_description'    => 'fixture',
			'download_keywords'       => '',
			'download_filesize'       => 12,
			'download_requested'      => 0,
			'download_category'       => 0,
			'download_active'         => 1,
			'download_datestamp'      => time() - 3600,
			'download_thumb'          => '',
			'download_image'          => '',
			'download_comment'        => 0,
			'download_class'          => 0,
			'download_mirror'         => '',
			'download_mirror_type'    => 0,
			'download_visible'        => 0,
		), $columns);
	}

	/**
	 * @param array $columns the columns this download category is about
	 * @return array an e107_download_category row, every other column empty or at its default
	 */
	public static function downloadCategory(array $columns)
	{
		return array_merge(array(
			'download_category_name'        => '',
			'download_category_description' => 'fixture',
			'download_category_icon'        => '',
			'download_category_parent'      => 0,
			'download_category_class'       => 0,
			'download_category_order'       => 1,
			'download_category_sef'         => '',
		), $columns);
	}

	/**
	 * @param array $columns the columns this news item is about
	 * @return array an e107_news row, every other column empty or at its default
	 */
	public static function news(array $columns)
	{
		return array_merge(array(
			'news_title'            => '',
			'news_sef'              => '',
			'news_body'             => '',
			'news_extended'         => '',
			'news_meta_keywords'    => '',
			'news_meta_description' => '',
			'news_datestamp'        => 0,
			'news_author'           => 0,
			'news_category'         => 0,
			'news_allow_comments'   => 0,
			'news_start'            => 0,
			'news_end'              => 0,
			'news_class'            => '0',
			'news_render_type'      => '0',
			'news_summary'          => '',
			'news_thumbnail'        => '',
		), $columns);
	}

	/**
	 * @param string $title how the test finds the item again
	 * @param array $columns news columns that differ from a published item everybody can read
	 * @return array an e107_news row
	 */
	public static function publishedNews($title, array $columns = array())
	{
		return self::news(array_merge(array(
			'news_title'     => $title,
			'news_body'      => 'body',
			'news_class'     => '0',
			'news_author'    => 1,
			'news_datestamp' => time() - 60,
		), $columns));
	}

	/**
	 * @param array $columns the columns this news submission is about
	 * @return array an e107_submitnews row waiting for approval, every other column empty or a member's
	 */
	public static function submittedNews(array $columns)
	{
		return array_merge(array(
			'submitnews_name'        => 'member',
			'submitnews_email'       => 'member@example.invalid',
			'submitnews_user'        => 1,
			'submitnews_title'       => '',
			'submitnews_category'    => 1,
			'submitnews_item'        => 'words',
			'submitnews_datestamp'   => time(),
			'submitnews_ip'          => '127.0.0.1',
			'submitnews_auth'        => 0,
			'submitnews_file'        => '',
			'submitnews_keywords'    => '',
			'submitnews_description' => '',
			'submitnews_summary'     => '',
			'submitnews_media'       => '',
		), $columns);
	}

	/**
	 * @param array $columns the columns this menu placement is about
	 * @return array an e107_menus row, every other column empty or at its default
	 */
	public static function menu(array $columns)
	{
		return array_merge(array(
			'menu_name'     => '',
			'menu_location' => 0,
			'menu_order'    => 0,
			'menu_class'    => '0',
			'menu_pages'    => '',
			'menu_path'     => '',
			'menu_layout'   => '',
			'menu_parms'    => '',
		), $columns);
	}

	/**
	 * @param int $userId
	 * @param int $join the account's user_join, which a passkey is stored under
	 * @param string $name what tells it apart from the account's others
	 * @return array an e107_passkey row that no browser can answer for
	 */
	public static function passkey($userId, $join, $name)
	{
		return array(
			'passkey_user_id'         => $userId,
			'passkey_user_join'       => $join,
			'passkey_credential_hash' => hash('sha256', $userId.'.'.$name),
			'passkey_credential_id'   => rtrim(strtr(base64_encode(hash('sha256', $userId.'.'.$name, true)), '+/', '-_'), '='),
			'passkey_public_key'      => 'Y29zZQ',
			'passkey_algorithm'       => -7,
			'passkey_user_handle'     => rtrim(strtr(base64_encode(hash('sha256', 'handle.'.$userId, true)), '+/', '-_'), '='),
			'passkey_rp_id'           => 'example.org',
			'passkey_transports'      => '',
			'passkey_name'            => $name,
			'passkey_created'         => 100,
		);
	}

	/**
	 * @param array $columns the columns this page is about
	 * @return array an e107_page row, every other column empty or at its default
	 */
	public static function page(array $columns)
	{
		return array_merge(array(
			'page_title'        => '',
			'page_sef'          => '',
			'page_subtitle'     => '',
			'page_chapter'      => 0,
			'page_metatitle'    => '',
			'page_metakeys'     => '',
			'page_metadscr'     => '',
			'page_metaimage'    => '',
			'page_metarobots'   => '',
			'page_text'         => '',
			'page_author'       => 0,
			'page_datestamp'    => 0,
			'page_rating_flag'  => 0,
			'page_comment_flag' => 0,
			'page_password'     => '',
			'page_class'        => '0',
			'page_ip_restrict'  => '',
			'page_template'     => '',
			'page_order'        => 9999,
			'page_fields'       => '',
			'menu_name'         => '',
			'menu_title'        => '',
			'menu_text'         => '',
			'menu_image'        => '',
			'menu_icon'         => '',
			'menu_template'     => '',
			'menu_class'        => '0',
			'menu_button_url'   => '',
			'menu_button_text'  => '',
		), $columns);
	}

	/**
	 * @param array $columns the columns this extended user field is about
	 * @return array an e107_user_extended_struct row, every other column empty, e_UC_PUBLIC, order 1 or at its default
	 */
	public static function userExtendedStruct(array $columns)
	{
		return array_merge(array(
			'user_extended_struct_name'       => '',
			'user_extended_struct_text'       => '',
			'user_extended_struct_type'       => 0,
			'user_extended_struct_parms'      => '',
			'user_extended_struct_values'     => '',
			'user_extended_struct_default'    => '',
			'user_extended_struct_read'       => 0,
			'user_extended_struct_write'      => 0,
			'user_extended_struct_required'   => 0,
			'user_extended_struct_signup'     => 0,
			'user_extended_struct_applicable' => 0,
			'user_extended_struct_order'      => 1,
			'user_extended_struct_parent'     => 0,
		), $columns);
	}

	/**
	 * @param array $columns the columns this member is about
	 * @return array an e107_user row, every other column empty or at its default
	 */
	public static function user(array $columns)
	{
		return array_merge(array(
			'user_name'      => '',
			'user_loginname' => '',
			'user_password'  => '',
			'user_email'     => '',
			'user_join'      => 0,
			'user_ban'       => 0,
			'user_class'     => '',
			'user_admin'     => 0,
			'user_perms'     => '',
			'user_prefs'     => '',
			'user_signature' => '',
			'user_realm'     => '',
		), $columns);
	}

	/**
	 * @param string $name login name, display name and the local part of the address
	 * @param array $columns the other columns this member is about
	 * @return array an e107_user row in the members' class
	 */
	public static function member($name, array $columns = array())
	{
		return self::user(array_merge(array(
			'user_name'      => $name,
			'user_loginname' => $name,
			'user_login'     => $name,
			'user_email'     => $name.'@example.com',
			'user_class'     => '253',
		), $columns));
	}
}
