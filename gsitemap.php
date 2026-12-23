<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Plugin supporting file - gsitemap
 *
 * $Source: /cvs_backup/e107_0.8/gsitemap.php,v $
 * $Revision$
 * $Date$
 * $Author$
 *
*/
require_once("class2.php");
if(!e107::isInstalled('gsitemap'))
{ 
	e107::redirect();
	exit();
}

e107::lan('gsitemap'); 



class gsitemap_xml
{
	function __construct()
	{

		$items = [];

		// Gsitemap Addon.
		if(!empty($_GET['plug']) && !empty($_GET['func']))
		{
			if(!is_string($_GET['plug']) || !is_string($_GET['func']) || !e107::isInstalled($_GET['plug']))
			{
				exit;
			}

			$obj = e107::getAddon($_GET['plug'], 'e_gsitemap');

			if($this->isPublishedSitemap($obj, $_GET['func']) && ($items = e107::callMethod($obj, $_GET['func'])))
			{
				$this->renderXML($items);
			}

		}
		elseif(!empty($_GET['index'])) // Sitemap index.
		{
			$this->renderSitemapIndex();
		}
		else // From Gsitemap Database Table.
		{
			$this->renderXML();
		}


	}

	/**
	 * Has the addon offered this method as a sitemap of its own?
	 *
	 * e_gsitemap::config() is where a plugin names the methods it means to be
	 * fetched over the web. Anything else on the class is internal, and
	 * method_exists() on its own hands an anonymous caller every one of them.
	 *
	 * @param object|null $obj e_gsitemap addon instance
	 * @param string $func method name from the query string
	 * @return bool
	 */
	private function isPublishedSitemap($obj, $func)
	{
		if(!is_object($obj) || !method_exists($obj, 'config'))
		{
			return false;
		}

		$config = $obj->config();

		if(empty($config) || !is_array($config))
		{
			return false;
		}

		foreach($config as $sitemap)
		{
			if(!empty($sitemap['function']) && $sitemap['function'] === $func)
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * @param $items
	 * @return void
	 */
	function renderXML($items=array())
	{
		header('Content-type: application/xml', TRUE);
		$xml = "<?xml version='1.0' encoding='UTF-8'?>
		<urlset xmlns='http://www.sitemaps.org/schemas/sitemap/0.9' xmlns:image='https://www.google.com/schemas/sitemap-image/1.1'>";

		if(empty($items))
		{
			$smArray = e107::getDb()->createQueryBuilder()
				->select('*')->from('gsitemap')
				->where(\e107\Userclass\Membership::current()->predicate('gsitemap_active'))
				->orderBy('gsitemap_order')
				->fetchAll();
			$xml .= $this->renderXMLItems($smArray,  'gsitemap_');
		}
		else
		{
			$xml .= $this->renderXMLItems($items);
		}


		$xml .= "
		</urlset>";

		echo $xml;



	}



	/**
	 * @param array $data rows from the gsitemap table, or items from an addon
	 * @param string $prefix column prefix of the rows in $data
	 * @return string
	 *
	 * The stored table states its userclass in gsitemap_active, which
	 * {@see gsitemap_xml::renderXML()} filters in the query. The 'class' key an
	 * addon may attach to an item it generates has no column behind it, so it is
	 * answered here.
	 */
	function renderXMLItems($data, $prefix = '')
	{
		$tp = e107::getParser();

		$xml = '';

		foreach($data as $sm)
		{
			if(isset($sm[$prefix.'class']) && !check_class($sm[$prefix.'class']))
			{
				continue;
			}

			$url = $sm[$prefix.'url'];

			if(substr($url, 0, 1) === '/')
			{
				 $url = ltrim($url, '/');
			}

			$loc = (strpos($url, 'http') === 0) ? $url : SITEURL.$tp->replaceConstants($url,true);
			$xml .= "
			<url>
				<loc>".$loc."</loc>";

			if(!empty($sm[$prefix.'image']))
			{
				$imgUrl = $sm[$prefix.'image'];

				if($imgUrl[0] === '/')
				{
					 $imgUrl = ltrim($imgUrl, '/');
				}

				$imgUrl = (strpos($imgUrl, 'http') === 0) ? $imgUrl : SITEURL.$tp->replaceConstants($imgUrl,true);

				$xml .= "
				<image:image>
                    <image:loc>".$imgUrl."</image:loc>
                </image:image>";
			}

			$xml .= "	
				<lastmod>".date('c', (int) $sm[$prefix.'lastmod'])."</lastmod>
		      	<changefreq>".$sm[$prefix.'freq']."</changefreq>
		      	<priority>".$sm[$prefix.'priority']."</priority>
			</url>";
		}

		return $xml;

	}


	/**
	 * Generates a Sitemap Index containing references to multiple sitemaps.
	 *
	 * @param array $sitemaps An array of sitemaps, where each item is an associative array with keys:
	 *                        - 'loc' (string): The full URL of the sitemap.
	 *                        - 'lastmod' (int|null): A timestamp representing the last modification date of the sitemap (optional).
	 * @return void
	 */
	function renderSitemapIndex()
	{
		header('Content-type: application/xml', true);

		// Begin the sitemap index
		$xml = "<?xml version='1.0' encoding='UTF-8'?>\n";
		$xml .= "<sitemapindex xmlns='http://www.sitemaps.org/schemas/sitemap/0.9'>\n";

		$obj = e107::getAddon('gsitemap', 'e_url');

		$sitemaps = [];

		if($items = e107::callMethod($obj, 'config'))
		{
			foreach($items as $key => $val)
			{
				if($key == 'sitemaps' || $key == 'index')
				{
					continue;
				}

				$sitemaps[] = ['loc' => e107::url('gsitemap',$key, null, ['mode'=>'full']), 'lastmod' => (time() - 86400)];
			}
		}


		foreach($sitemaps as $sitemap)
		{
			$xml .= "<sitemap>\n";
			$xml .= "\t<loc>{$sitemap['loc']}</loc>\n";


			if(!empty($sitemap['lastmod'])) // Optional: Include the last modified date, if available
			{
				$xml .= "\t<lastmod>" . date('c', (int) $sitemap['lastmod']) . "</lastmod>\n";
			}

			$xml .= "</sitemap>\n";
		}


		$xml .= "</sitemapindex>";

		// Output the XML
		echo $xml;
	}

}



// HTML below.

if(e_QUERY == "show" || !empty($_GET['show']))
{
	e107::canonical('gsitemap');
	e107::route('gsitemap/index');

	require_once(HEADERF);

	$nfArray = e107::getDb()->createQueryBuilder()
		->select('*')->from('gsitemap')
		->where(\e107\Userclass\Membership::current()->predicate('gsitemap_active'))
		->orderBy('gsitemap_order')
		->fetchAll();

	$tp = e107::getParser();

	if(deftrue('BOOTSTRAP'))
	{
		$bread = array(
			0 => array('text' => $tp->toHTML(GSLAN_Name), 'url'=> null ) // e107::url('gsitemap','index')
		);
		$text = e107::getForm()->breadcrumb($bread);
		e107::breadcrumb($bread);
	}
	else
	{
		$text = '';
	}

	$text .= "<div style='text-align:left' class='gsitemap'><ul>";

	foreach($nfArray as $nfa)
	{
		$url = (substr($nfa['gsitemap_url'],0,4)== "http")? $nfa['gsitemap_url'] : SITEURL.$tp->replaceConstants($nfa['gsitemap_url'],TRUE);
		$text .= "<li>".$tp->toHTML($tp->attributeValue($nfa['gsitemap_cat']),"","defs").": <a href='".$url."'>".$tp->toHTML($tp->storedHtmlWithoutScript($nfa['gsitemap_name'], false),"","defs")."</a></li>\n";
	}
	$text .= "</ul></div>";

	e107::getRender() -> tablerender(GSLAN_Name, $text);

	require_once(FOOTERF);
	exit;
}

new gsitemap_xml;



