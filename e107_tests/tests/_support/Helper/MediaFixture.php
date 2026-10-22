<?php

namespace Helper;

/** Media library rows a Cest seeds, naming only the columns it tests. */
class MediaFixture extends AppFixture
{
	/**
	 * @param array $row columns that differ from a public image in _common_image
	 * @return int media_id
	 */
	public function haveMediaItem(array $row)
	{
		return (int) $this->db()->haveInDatabase('e107_core_media', array_merge(array(
			'media_type'        => 'image/png',
			'media_name'        => '',
			'media_caption'     => '',
			'media_description' => '',
			'media_category'    => '_common_image',
			'media_datestamp'   => time(),
			'media_author'      => 1,
			'media_url'         => '',
			'media_size'        => 0,
			'media_dimensions'  => '',
			'media_userclass'   => '0',
			'media_usedby'      => '',
			'media_tags'        => '',
		), $row));
	}

	/**
	 * @param array $row columns that differ from a category every visitor may see
	 * @return int media_cat_id
	 */
	public function haveMediaCategory(array $row)
	{
		return (int) $this->db()->haveInDatabase('e107_core_media_cat', array_merge(array(
			'media_cat_owner'    => '',
			'media_cat_category' => '',
			'media_cat_title'    => '',
			'media_cat_sef'      => '',
			'media_cat_diz'      => '',
			'media_cat_class'    => 0,
			'media_cat_image'    => '',
			'media_cat_order'    => 0,
		), $row));
	}
}
