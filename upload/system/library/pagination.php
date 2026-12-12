<?php
/**
 * @package		OpenCart
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 * @link		https://www.opencart.com
*/

/**
* Pagination class
*/
class Pagination {
	public $total = 0;
	public $page = 1;
	public $limit = 20;
	public $num_links = 8;
	public $url = '';
	public $text_first = '|&lt;';
	public $text_last = '&gt;|';
	public $text_next = '&gt;';
	public $text_prev = '&lt;';

	/**
	 * Skip the page query parameter on the first page. A placeholder in
	 * the path still needs its numeric value, including on page one.
	 */
	private function pageUrl($url, $page) {
		if ($page === 1) {
			$url = preg_replace('/\?page=\{page\}&(?:amp;)?/', '?', $url);
			$url = preg_replace('/(?:\?|&(?:amp;)?)page=\{page\}(?=[&#]|$)/', '', $url);
		}

		return htmlspecialchars(str_replace('{page}', (string)$page, $url), ENT_QUOTES, 'UTF-8', false);
	}

	/**
	 * @return string
	 */
	public function render() {
		$limit = (int)$this->limit;
		$num_pages = (int)ceil($this->total / ($limit > 0 ? $limit : 10));

		if ($num_pages <= 1) {
			return '';
		}

		$page = max(1, min((int)$this->page, $num_pages));
		$num_links = max(1, min((int)$this->num_links, $num_pages));
		$start = max(1, min($page - (int)floor($num_links / 2), $num_pages - $num_links + 1));
		$end = $start + $num_links - 1;
		$url = str_ireplace('%7Bpage%7D', '{page}', $this->url);
		$output = '<ul class="pagination">';

		if ($page > 1) {
			$output .= '<li><a href="' . $this->pageUrl($url, 1) . '">' . $this->text_first . '</a></li>';
			$output .= '<li><a href="' . $this->pageUrl($url, $page - 1) . '" rel="prev">' . $this->text_prev . '</a></li>';
		}

		for ($i = $start; $i <= $end; $i++) {
			if ($page === $i) {
				$output .= '<li class="active"><span aria-current="page">' . $i . '</span></li>';
			} else {
				$output .= '<li><a href="' . $this->pageUrl($url, $i) . '">' . $i . '</a></li>';
			}
		}

		if ($page < $num_pages) {
			$output .= '<li><a href="' . $this->pageUrl($url, $page + 1) . '" rel="next">' . $this->text_next . '</a></li>';
			$output .= '<li><a href="' . $this->pageUrl($url, $num_pages) . '">' . $this->text_last . '</a></li>';
		}

		return $output . '</ul>';
	}
}
