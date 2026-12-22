<?php

namespace Helper;

use Test\Rows;

/** Media library rows a Cest seeds, naming only the columns it tests. */
class MediaFixture extends AppFixture
{
	/**
	 * @param array $row columns that differ from a public image in _common_image
	 * @return int media_id
	 */
	public function haveMediaItem(array $row)
	{
		return (int) $this->db()->haveInDatabase('e107_core_media', Rows::media($row));
	}

	/**
	 * @param array $row columns that differ from a category every visitor may see
	 * @return int media_cat_id
	 */
	public function haveMediaCategory(array $row)
	{
		return (int) $this->db()->haveInDatabase('e107_core_media_cat', Rows::mediaCategory($row));
	}
}
