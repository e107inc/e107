<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2009 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 *
 *
 * $Source: /cvs_backup/e107_0.8/e107_handlers/search_class.php,v $
 * $Revision$
 * $Date$
 * $Author$
 */

if (!defined('e107_INIT')) { exit; }


/**
 *
 */
class e_search
{
	
	var $query;
	var $text;
	var $pos;
	public $bullet;
	private $keywords = ['split' => [], 'wildcard' => [], 'boolean' => [], 'match' => [], 'exact' => []];
	var $stopwords_php = "|a|about|an|and|are|as|at|be|by|com|edu|for|from|how|i|in|is|it|of|on|or|that|the|this|to|was|what|when|where|who|will|with|the|www|";
	var $stopwords_mysql = "|a|a's|able|about|above|according|accordingly|across|actually|after|afterwards|again|against|ain't|all|allow|allows|almost|alone|along|already|also|although|always|am|among|amongst|an|and|another|any|anybody|anyhow|anyone|anything|anyway|anyways|anywhere|apart|appear|appreciate|appropriate|are|aren't|around|as|aside|ask|asking|associated|at|available|away|awfully|be|became|because|become|becomes|becoming|been|before|beforehand|behind|being|believe|below|beside|besides|best|better|between|beyond|both|brief|but|by|c'mon|c's|came|can|can't|cannot|cant|cause|causes|certain|certainly|changes|clearly|co|com|come|comes|concerning|consequently|consider|considering|contain|containing|contains|corresponding|could|couldn't|course|currently|definitely|described|despite|did|didn't|different|do|does|doesn't|doing|don't|done|down|downwards|during|each|edu|eg|eight|either|else|elsewhere|enough|entirely|especially|et|etc|even|ever|every|everybody|everyone|everything|everywhere|ex|exactly|example|except|far|few|fifth|first|five|followed|following|follows|for|former|formerly|forth|four|from|further|furthermore|get|gets|getting|given|gives|go|goes|going|gone|got|gotten|greetings|had|hadn't|happens|hardly|has|hasn't|have|haven't|having|he|he's|hello|help|hence|her|here|here's|hereafter|hereby|herein|hereupon|hers|herself|hi|him|himself|his|hither|hopefully|how|howbeit|however|i|i'd|i'll|i'm|i've|ie|if|ignored|immediate|in|inasmuch|inc|indeed|indicate|indicated|indicates|inner|insofar|instead|into|inward|is|isn't|it|it'd|it'll|it's|its|itself|just|keep|keeps|kept|know|knows|known|last|lately|later|latter|latterly|least|less|lest|let|let's|like|liked|likely|little|look|looking|looks|ltd|mainly|many|may|maybe|me|mean|meanwhile|merely|might|more|moreover|most|mostly|much|must|my|myself|name|namely|nd|near|nearly|necessary|need|needs|neither|never|nevertheless|new|next|nine|no|nobody|non|none|noone|nor|normally|not|nothing|novel|now|nowhere|obviously|of|off|often|oh|ok|okay|old|on|once|one|ones|only|onto|or|other|others|otherwise|ought|our|ours|ourselves|out|outside|over|overall|own|particular|particularly|per|perhaps|php|placed|please|plus|possible|presumably|probably|provides|que|quite|qv|rather|rd|re|really|reasonably|regarding|regardless|regards|relatively|respectively|right|said|same|saw|say|saying|says|second|secondly|see|seeing|seem|seemed|seeming|seems|seen|self|selves|sensible|sent|serious|seriously|seven|several|shall|she|should|shouldn't|since|six|so|some|somebody|somehow|someone|something|sometime|sometimes|somewhat|somewhere|soon|sorry|specified|specify|specifying|still|sub|such|sup|sure|t's|take|taken|tell|tends|th|than|thank|thanks|thanx|that|that's|thats|the|their|theirs|them|themselves|then|thence|there|there's|thereafter|thereby|therefore|therein|theres|thereupon|these|they|they'd|they'll|they're|they've|think|third|this|thorough|thoroughly|those|though|three|through|throughout|thru|thus|to|together|too|took|toward|towards|tried|tries|truly|try|trying|twice|two|un|under|unfortunately|unless|unlikely|until|unto|up|upon|us|use|used|useful|uses|using|usually|value|various|very|via|viz|vs|want|wants|was|wasn't|way|we|we'd|we'll|we're|we've|welcome|well|went|were|weren't|what|what's|whatever|when|whence|whenever|where|where's|whereafter|whereas|whereby|wherein|whereupon|wherever|whether|which|while|whither|who|who's|whoever|whole|whom|whose|why|will|willing|wish|with|within|without|won't|wonder|would|would|wouldn't|yes|yet|you|you'd|you'll|you're|you've|your|yours|yourself|yourselves|zero|";
	var $params;
	public $stop_keys = array();

	/**
	 * @param $query
	 */
	function __construct($query = '')
	{
		$tp = e107::getParser();
		$this->query = (string) $query;

		$this->bullet = '';

		preg_match_all('/(\W?".*?")|(.*?)(\s|$)/', $this->query, $boolean_keys);
		$this->keywords['split'] = array_unique(array_filter(str_replace('"', '', array_merge($boolean_keys[1], $boolean_keys[2]))));
		sort($this->keywords['split']);

		foreach ($this -> keywords['split'] as $k_key => $key)
		{
			if (!$this -> stopword($key)) {
				if ($key[($tp->ustrlen($key) - 1)] == '*') {
					$this -> keywords['wildcard'][$k_key] = TRUE;
					$key = $tp->usubstr($key, 0, -1);
				} else {
					$this -> keywords['wildcard'][$k_key] = FALSE;
				}
				if ($key[0] == '+') {
					$this -> keywords['boolean'][$k_key] = '+';
					$this -> keywords['match'][$k_key] = (string) substr($key, 1);
				} else if ($key[0] == '-') {
					$this -> keywords['boolean'][$k_key] = '-';
					$this -> keywords['match'][$k_key] = (string) substr($key, 1);
				} else {
					$this -> keywords['boolean'][$k_key] = FALSE;
					$this -> keywords['match'][$k_key] = $key;
				}
				$this -> keywords['exact'][$k_key] = $tp->ustrpos($key, ' ') !== false;
				$this -> keywords['match'][$k_key] = $tp -> toDB($this -> keywords['match'][$k_key]);
			}
			 else {
				unset ($this -> keywords['split'][$k_key]);
			}
		}
	}


	/**
	 * @param $get
	 * @return void
	 */
	function setParams($get = array())
	{
		$this->params = $get;
	}

	/**
	 * @return mixed
	 */
	function getParams()
	{
		return $this->params;
	}

	/**
	 * The member an advanced author filter picked: the author field sends a user id, and an address may still carry a name.
	 *
	 * @param mixed $author the filter's value
	 * @return int the user id, or 0 when the value is not one
	 */
	public function authorId($author)
	{
		return ((is_string($author) || is_int($author)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $author)) ? (int) $author : 0;
	}


	/**
	 * Escape a keyword so the server matches it as text rather than compiling it
	 * as a pattern, doubled because the SQL string literal it is spliced into eats
	 * one level of backslash before the engine reads it.
	 *
	 * @param string $value keyword, already through {@see e_parse::toDB()}
	 * @return string
	 */
	private function quoteRegexpLiteral($value)
	{
		return str_replace('\\', '\\\\', addcslashes((string) $value, '.\\+*?[^]$(){}=!<>|:-#/'));
	}

	/**
	 * Escape a keyword so the deprecated table-marker rewrite in {@see e_db::gen()} cannot reach a # that follows whitespace inside the literal this is spliced into.
	 *
	 * @param string $value keyword, already through {@see e_parse::toDB()}
	 * @return string
	 */
	private function quoteFullTextLiteral($value)
	{
		return addcslashes((string) $value, '#');
	}


	/**
	 * "The reader may see what the [hide] blocks in $field hold", as an SQL condition on the row; '' where nobody may. A handler whose pages open them to some readers overrides it.
	 *
	 * @param string $field one of the handler's search fields, as it names it
	 * @return string
	 */
	protected function hideBlocksOpenSql($field)
	{
		return '';
	}


	/**
	 * Whether a text with a [hide] block closed to the reader can be found by the part in front of it: in a search of two fields or more, for up to eight words, with none of them left out.
	 *
	 * @param string[] $search_fields
	 * @return bool
	 */
	private function findsTextBeforeHide($search_fields)
	{
		return count($search_fields) > 1 && count($this->keywords['match']) <= 8 && !in_array('-', $this->keywords['boolean'], true);
	}


	/**
	 * Whether the part of a text in front of its first [hide block is found by the words searched for, and with which weight. A word of fewer than four letters, which not every index holds, counts for nothing; a search that requires one finds none.
	 *
	 * @param string $field developer SQL
	 * @return string[] two SQL expressions, 'found' and 'weight'
	 */
	private function frontTextSql($field)
	{
		$part = e107::getBB()->textBeforeHideTagSql($field);
		$none = array('found' => '0', 'weight' => '0');
		$words = array();
		$required = array();
		$optional = array();

		foreach ($this->keywords['match'] as $k_key => $word)
		{
			if ($this->keywords['wildcard'][$k_key] || e107::getParser()->ustrlen($word) >= 4)
			{
				$words[$k_key] = $word;
			}
			elseif ($this->keywords['boolean'][$k_key] === '+')
			{
				return $none;
			}
		}

		if (!$words)
		{
			return $none;
		}

		foreach ($words as $k_key => $word)
		{
			$found = '('.$part." REGEXP '(^|[^[:alnum:]_])".$this->quoteRegexpLiteral($word).($this->keywords['wildcard'][$k_key] ? '' : '([^[:alnum:]_]|$)')."')";

			if ($this->keywords['boolean'][$k_key] === '+')
			{
				$required[] = $found;
			}
			else
			{
				$optional[] = $found;
			}
		}

		$found = '('.($required ? implode(' AND ', $required) : implode(' OR ', $optional)).')';

		return array('found' => $found, 'weight' => $this->countedWeightSql($found, $optional, (bool) $required));
	}


	/**
	 * The weight MyISAM gives a text: one for each word of a plain search; one for all the +words together, and a third for each other word.
	 *
	 * @param string   $found    whether the text is a hit, as an SQL expression
	 * @param string[] $optional whether it holds each of the words without a +, as SQL expressions
	 * @param bool     $required whether the search has a +word
	 * @return string
	 */
	private function countedWeightSql($found, array $optional, $required)
	{
		if (!$optional || (!$required && count($optional) === 1))
		{
			return $found;
		}

		$held = implode(' + ', $optional);

		return '('.$found.' * '.($required ? '(1 + ('.$held.') / 3)' : 'GREATEST(1, '.$held.')').')';
	}


	/**
	 * Whether MATCH ... AGAINST weighs a row by its own words alone, as MyISAM and Aria do.
	 *
	 * @param string $table the tables of a search, each after a # but the first
	 * @return bool
	 */
	private function weighsRowsAlone($table)
	{
		preg_match_all('/#(\w+)/', '#'.$table, $found);
		$sql = e107::getDb();

		foreach (array_unique($found[1]) as $name)
		{
			$sql->gen("SELECT ENGINE AS table_engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '".MPREFIX.$sql->hasLanguage($name)."'");
			$row = $sql->fetch();

			if (!$row || !in_array(strtolower((string) $row['table_engine']), array('myisam', 'aria')))
			{
				return false;
			}
		}

		return true;
	}


	/**
	 * The weight of a row for the words searched for, as MyISAM gives it, from which of them $field holds.
	 *
	 * @param string $field developer SQL
	 * @param string $match the whole search on $field, as an SQL expression
	 * @return string
	 */
	private function weightSql($field, $match)
	{
		$required = in_array('+', $this->keywords['boolean'], true);
		$words = array();

		foreach ($this->keywords['match'] as $k_key => $word)
		{
			$counts = !$this->keywords['boolean'][$k_key] && strpos($word, '~') !== 0;
			$word = trim(preg_replace('/[^\p{L}\p{M}\p{N}_]+/u', ' ', $word));

			if ($counts && $word !== '')
			{
				$word = strpos($word, ' ') !== false ? '"'.$word.'"' : $word.($this->keywords['wildcard'][$k_key] ? '*' : '');
				$words[] = "(MATCH(".$field.") AGAINST ('".$this->quoteFullTextLiteral($word)."' IN BOOLEAN MODE) > 0)";
			}
		}

		return $this->countedWeightSql('('.$match.' <> 0)', $words, $required);
	}


	/**
	 * @param $table
	 * @param $return_fields
	 * @param $search_fields
	 * @param $weights
	 * @param $handler
	 * @param $no_results
	 * @param $where
	 * @param $order
	 * @return array
	 */
	public function parsesearch($table, $return_fields, $search_fields, $weights, $handler, $no_results, $where, $order)
	{
		global $query, $search_prefs, $pre_title, $pre_title_alt, $search_chars, $search_res, $result_flag;
		
		
		$sql = e107::getDb('search');
		$tp = e107::getParser();
		
		if($handler == 'self') //v2 use 'compile' function inside e_search.php;
		{
			$handler = array($this,'compile');	
		}
		
		if(is_array($return_fields))
		{
			$return_fields = implode(", ",$return_fields);	
		}
		
		$this -> query = $tp -> toDB($query);
		$hideOpen = array();
		$closedColumns = '';

		foreach ($search_fields as $field_key => $field)
		{
			$hideOpen[$field_key] = $this->hideBlocksOpenSql($field);
			$closedColumns .= ', '.e107::getBB()->closedHideBlockSql($field, $hideOpen[$field_key]).' AS hide_blocks_closed_'.(count($hideOpen) - 1);
		}

		$match_query = '';

		$findsTextBeforeHide = $this->findsTextBeforeHide($search_fields);

		if (!$search_prefs['mysql_sort']) 
		{
			if(e_DEBUG)
			{
				echo e107::getMessage()->addDebug("Using PHP Sort Method")->render();;
			}

			$field_operator = 'AND ';
			$nonWordChar = '[^[:alnum:]_]';
			foreach ($this -> keywords['match'] as $k_key => $key)
			{
				$boolean_regex = '';
				$is_wildcard = $this -> keywords['wildcard'][$k_key];

				if ($this -> keywords['boolean'][$k_key] == '+')
				{
					$key_operator = 'OR ';
					$break = TRUE;
					$no_exact = TRUE;
				}
				elseif ($this -> keywords['boolean'][$k_key] == '-')
				{
					foreach ($this -> keywords as $unset_key => $unset_value) 
					{
						unset($this -> keywords[$unset_key][$k_key]);
					}
					$key_operator = 'AND ';
					$boolean_regex = 'NOT';
					$no_exact = TRUE;
				} 
				elseif (!isset($break))
				{
					$key_operator = 'OR ';
					if (isset($switch)) 
					{
						$field_operator = 'OR ';
					}
					$switch = TRUE;
				} 
				else 
				{
					break;
				}

				$match_query .= isset($uninitial_field) ? " ".$field_operator." (" : "(";
				$uninitial_field = TRUE;

				if ($is_wildcard || !$search_prefs['boundary'])
				{
					$wildcard = '';
				}
				else
				{
					$wildcard = '('.$nonWordChar.'|$)';
				}

				$key_count = 1;
				$quoted_key = $this->quoteRegexpLiteral($key);

				foreach ($search_fields as $field_key => $field)
				{
					$regexp = $search_prefs['boundary'] ? '(^|'.$nonWordChar.')'.$quoted_key.$wildcard : $quoted_key;
					$test = e107::getBB()->comparisonOfReadableTextSql($field, $hideOpen[$field_key], $boolean_regex." REGEXP '".$regexp."'", $findsTextBeforeHide);
					$match_query .= $boolean_regex ? " (".$field." IS NULL OR ".$test.") " : " ".$test." ";
					if ($key_count != count($search_fields)) {
						$match_query .= $key_operator;
					}
					$key_count++;
				}

				$match_query .= ")";
			}

			if ($order)
			{
				$sql_order = 'ORDER BY ';
				$order_count = count($order);
				$i = 1;
				foreach ($order as $sort_key => $sort_value)
				{
					$sql_order .= $sort_key.' '.$sort_value;
					if ($i != $order_count)
					{
						$sql_order .= ', ';
					}
					$i++;
				}
			} else
			{
				$sql_order = '';
			}

			$limit = $search_prefs['php_limit'] ? ' LIMIT 0,'.$search_prefs['php_limit'] : '';

			$sql_query = ($match_query === '') ? ''
				: "SELECT ".$return_fields.$closedColumns." FROM #".$table." WHERE ".$where." (".$match_query.") ".$sql_order.$limit.";";

			$keycount = !empty($this->keywords['split']) ? count($this->keywords['split']) : 0;

			if(!empty($keycount) && (strpos($query, '"') === false) && (!isset($no_exact)))
			{
				$exact_query[] = $query;
				$this->keywords['split'] = array_merge($exact_query, $this->keywords['split']);
			}
		}
		else // MySQL Sorting.
		{

			if(e_DEBUG)
			{
				e107::getDebug()->log("Using MYSQL Sort Method");
			}

			$this -> query = str_replace('&quot;', '"', $this -> query);
			$quoted_query = $this->quoteFullTextLiteral($this -> query);

			$weighsRowsAlone = $this->weighsRowsAlone($table);

			foreach ($search_fields as $field_key => $field)
			{
				$closed = e107::getBB()->closedHideBlockSql($field, $hideOpen[$field_key]);
				$match = "MATCH(".$field.") AGAINST ('".$quoted_query."' IN BOOLEAN MODE)";
				$front = ($findsTextBeforeHide && strpos($field, ',') === false) ? $this->frontTextSql($field) : null;
				$search_query[] = "(". varset($weights[$field_key],0.6)." * IF(".$closed.", ".($front ? $front['weight'] : '0').", ".($weighsRowsAlone ? $match : $this->weightSql($field, $match))."))";
				$field_query[] = $front ? "IF(".$closed.", ".$front['found'].", ".$match.")" : "(".$match." AND NOT ".$closed.")";
			}
			
			$match_query = implode(' + ', $search_query);
			$field_query = implode(' || ', $field_query);

			$sql_order = '';

			foreach ($order as $sort_key => $sort_value) 
			{
				$sql_order .= ', '.$sort_key.' '.$sort_value;
			}

			$limit = " LIMIT ".intval($result_flag).",".$search_res;
			
			$sql_query = "SELECT SQL_CALC_FOUND_ROWS ".$return_fields.", (".$match_query.") AS relevance FROM #".$table." WHERE ".$where." (".$field_query.") ORDER BY relevance DESC ".$sql_order.$limit.";";



		}

		if(E107_DBG_SQLQUERIES)
		{
			echo e107::getMessage()->addDebug(str_replace('#',MPREFIX,$sql_query))->render();
		}


		$ps = array('text' => '', 'results' => 0);
		$ps['results'] = ($sql_query === '') ? false : $sql->gen($sql_query);

		if ($ps['results'])
		{
			$display_row = array();

			if (!$search_prefs['mysql_sort'])
			 {
				$x = 0;
				foreach ($search_fields as $field_key => $field)
				{
					$crop_fields[] = preg_replace('/(.*?)\./', '', $field);
				}

				while ($row = $sql->fetch())
				{
					$weight = 0;
					$endweight = FALSE;
					foreach ($crop_fields as $field_key => $field)
					{
						$this -> text = (string) $row[$field];

						if (!empty($row['hide_blocks_closed_'.$field_key]))
						{
							$this -> text = $findsTextBeforeHide ? (string) substr($this -> text, 0, (int) stripos($this -> text, '[hide')) : '';
						}

						foreach ($this -> keywords['match'] as $k_key => $this -> query) 
						{
							if (stripos($this->text, $this->query) !== false)
							{
								if ($this -> keywords['exact'][$k_key] || $this -> keywords['boolean'][$k_key]) 
								{
									$weight += (($weights[$field_key] * 2) * ($keycount));
									$endweight = TRUE;
								} 
								else if (!$endweight)
								 {
									$weight += $weights[$field_key];
								}
							}
						}
						$endweight = FALSE;
						
					}
					foreach ($row as $r_key => $r_value) 
					{
						$qrow[$x][$r_key] = $r_value;
						$qrow[$x]['relevance'] = $weight;
						$qrow[$x]['search_id'] = $x;
					}
					$x++;
				}
	
				foreach($qrow as $info) 
				{
					$sortarr[] = $info['relevance'];
				}
				array_multisort($sortarr, SORT_DESC, $qrow, SORT_DESC);
				
				$result_number = ($x < ($result_flag + $search_res)) ? $x : $result_flag + $search_res;
				for ($i = $result_flag; $i < $result_number; $i++) {
					$display_row[] = $qrow[$i];
				}

			} else {
				while ($row = $sql ->fetch())
				{
					$display_row[] = $row;
				}
			}

			$output_array = array('text' => array());
			$whole_word = !empty($search_prefs['boundary']);
			$highlight_patterns = array();

			foreach (isset($this -> keywords['match']) ? $this -> keywords['match'] : array() as $match_id => $keyword)
			{
				$match_wildcard = $this -> keywords['wildcard'][$match_id];
				$boundary_start = $whole_word && preg_match('#^\w#', $keyword) ? '(?<!\w)' : '';
				$boundary_end = $whole_word && ($match_wildcard || preg_match('#\w$#', $keyword)) ? '(?!\w)' : '';
				$highlight_patterns[$match_id] = "#(".$boundary_start.preg_quote($keyword, '#').($match_wildcard ? ".*?" : "").$boundary_end.")#i";
			}

			foreach ($display_row as $row) 
			{
				$res = call_user_func($handler, $row);
				
				if (!$res['omit_result']) 
				{
					$matches = array($res['title'], $res['summary']);
					$endcrop = FALSE;
					$output = ''; // <!-- Start Search Block -->';
					$title = TRUE;

					if(!empty($matches))
					{

						foreach ($matches as $this -> text) 
						{
							$this -> text = $this -> toExcerptText($this -> text);


							if(!empty($this->keywords['match']))
							{


								foreach ($this -> keywords['match'] as $match_id => $this -> query) 
								{
									$offset = $this->queryOffset($this -> text);
									if ($offset !== FALSE) 
									{
										$this -> pos = $offset;
										if (!$endcrop && !$title) {
											$this -> parsesearch_crop();
											$endcrop = TRUE;
										}
										$this -> text = preg_replace($highlight_patterns[$match_id], "<mark>\\1</mark>", $this -> text);
									}
								}
							}


							if($title) 
							{
								if ($pre_title == 1)
								{
									$pre_title_output = $res['pre_title'];
								}
								elseif ($pre_title == 2)
								{
									$custom = trim(varset($pre_title_alt, ''));
									$pre_title_output = $custom !== '' ? $custom.' ' : '';
								}
								else
								{
									$pre_title_output = '';
								}

								$this -> text = $this -> bullet."<h4><a class='title visit' href='".$res['link']."'>".$pre_title_output.$this -> text."</a></h4>{DETAILS}<div>".$res['pre_summary'];
							} 
							elseif (!$endcrop) 
							{
								$this -> parsesearch_crop();
							}

							$output .= $this -> text;
							$title = FALSE;
						}
					}
					$display_rel = $search_prefs['relevance'] ? " | ".LAN_SEARCH_69.": ".round($row['relevance'], 1) : "";
					$output_array['text'][] = "<li>".str_replace('{DETAILS}',"<span class='text-muted'>".$res['detail'].$display_rel."</span>", $output).$tp->toText($res['post_summary'])."</div></li>\n\n";
				//	$ps['data'][] = $res;
				} 
				else 
				{
					$ps['results']--;
					$res['omit_result'] = FALSE;
				}
			}

			$ps['text'] = implode('', $output_array['text']);
		} 
		else 
		{
			$ps['text'] = $no_results;
		}
		if ($search_prefs['mysql_sort']) 
		{
			$ps['results'] = $sql->total_results;		// db class reads result of SELECT FOUND_ROWS() for us
		}
		return $ps;
	}


	/**
	 * Reduce a matched database field to the plain text an excerpt is built from.
	 *
	 * @param string $text
	 * @return string
	 */
	private function toExcerptText($text)
	{
		$text = e107::getParser()->toHTML((string) $text, true, 'emotes_off,scripts_off,no_make_clickable,no_hook,lb_nl');
		$text = strip_tags(str_ireplace(array('<br', '<hr'), array(' <br', ' <hr'), $text));
		$text = preg_replace('/\[\/?\w+(?:=[^\]]*)?\]/', ' ', $text);

		return trim(preg_replace('/\s+/', ' ', $text));
	}


	/**
	 * @return void
	 */
	function parsesearch_crop()
	{
		global $search_chars;
		$tp = e107::getParser();
		if ($tp->ustrlen($this -> text) > $search_chars) {
			$offset = $this->queryOffset($this -> text);
			$window = $search_chars - $tp->ustrlen($this -> query);
			if ($offset === FALSE || $offset < $window) {
				$this -> text = $tp->usubstr($this -> text, 0, $search_chars)."...";
			} else if ($offset > ($tp->ustrlen($this -> text) - $window)) {
				$this -> text = "...".$tp->usubstr($this -> text, ($tp->ustrlen($this -> text) - $window));
			} else {
				$start = max(0, $offset - round(($search_chars / 3)));
				$this -> text = ($start > 0 ? "..." : "").$tp->usubstr($this -> text, $start, $search_chars)."...";
			}
			$this -> pos = (int) $this->queryOffset($this -> text);
		}
	}


	/**
	 * Character offset of the first case-insensitive {@see e_search::$query} match in $text, or FALSE when the text does not carry one.
	 *
	 * @param string $text
	 * @return int|bool
	 */
	private function queryOffset($text)
	{
		if ((string) $this -> query === '')
		{
			return FALSE;
		}

		$tp = e107::getParser();
		$match_start = $tp->ustristr($text, $this -> query);

		return $match_start === FALSE ? FALSE : $tp->ustrlen($text) - $tp->ustrlen($match_start);
	}


	/**
	 * @param $key
	 * @return bool
	 */
	function stopword($key)
	{
		global $search_prefs;
		$tp = e107::getParser();
		if (trim($key, '+-*') === '') {
			$this -> stop_keys[] = $key;
			return TRUE;
		}
		if ($search_prefs['mysql_sort'] && ($key[0] == '+')) {
			$key = $tp->usubstr($key, 1);
		}
		if (($key[($tp->ustrlen($key) - 1)] != '*') && ($key[0] != '+')) {
			if ($tp->ustrlen($key) > 2) {
				if ($search_prefs['mysql_sort']) {
					$stopword_list = $this -> stopwords_mysql;
				} else {
					$stopword_list = $this -> stopwords_php;
				}
				if ($tp->ustrpos($stopword_list, '|'.$key.'|') !== FALSE) {
					$this -> stop_keys[] = $key;
					return TRUE;
				} else {
					return FALSE;
				}
			} else {
				$this -> stop_keys[] = $key;
				return TRUE;
			}
		} else {
			return FALSE;
		}
	}


	/**
	 * Resolve the file that provides a comment search handler.
	 *
	 * Core handlers live in e107_handlers/search/ and are named after the pref
	 * key; plugin handlers live in the plugin folder named by 'dir'.
	 *
	 * @param string $key handler key from the search_prefs 'comments_handlers' array
	 * @param array $value handler definition, eg. array('id' => 2, 'dir' => 'core', 'class' => '0')
	 * @return string path to the handler file, which is not guaranteed to exist
	 */
	public static function getCommentHandlerPath($key, $value)
	{
		$dir = varset($value['dir'], 'core');

		return ($dir === 'core') ? e_HANDLER.'search/comments_'.$key.'.php' : e_PLUGIN.$dir.'/search/search_comments.php';
	}


	/**
	 * Check whether the plugin behind a comment search handler is on disk and either installed or declared usable without installation.
	 *
	 * @param string $key handler key from the search_prefs 'comments_handlers' array
	 * @param array $value handler definition, eg. array('id' => 2, 'dir' => 'core', 'class' => '0')
	 * @return bool
	 * @see https://github.com/e107inc/e107/issues/5267
	 */
	public static function isCommentHandlerAvailable($key, $value)
	{
		$dir = varset($value['dir'], 'core');
		$plugin = ($dir === 'core') ? $key : $dir;

		if(empty($plugin))
		{
			return true;
		}

		if(!is_dir(e_PLUGIN.$plugin))
		{
			return false;
		}

		if(e107::isInstalled($plugin))
		{
			return true;
		}

		$file = e_PLUGIN.$plugin.'/plugin.xml';
		$source = is_readable($file) ? (string) file_get_contents($file) : '';
		$meta = ($source !== '') ? e107::getXml(false)->parseXml($source, false) : false;

		if(empty($meta['@attributes']['name']))
		{
			return false;
		}

		return !e_plugin::isInstallRequired($meta);
	}

}
