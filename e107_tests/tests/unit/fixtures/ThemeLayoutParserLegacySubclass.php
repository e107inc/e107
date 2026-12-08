<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A {@see e_theme_layout_parser} subclass written against v2.3.13, which overrides and calls {@see e_theme_layout_parser::resolveConstant()}.
 */
class ThemeLayoutParserLegacySubclass extends e_theme_layout_parser
{
	/**
	 * @param string $name
	 * @return string
	 */
	protected function resolveConstant($name)
	{
		if($name === 'LEGACY_LAYOUT_CONSTANT')
		{
			return '['.$name.']';
		}

		return parent::resolveConstant($name);
	}

	/**
	 * @param string $name
	 * @return string
	 */
	public function legacyResolve($name)
	{
		return $this->resolveConstant($name);
	}
}
