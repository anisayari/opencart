<?php
// Run from the project root with php tests/standalone/pagination.php.
require_once dirname(dirname(__DIR__)) . '/upload/system/library/pagination.php';
require_once dirname(dirname(__DIR__)) . '/upload/system/library/url.php';

function checkPagination($condition, $message) {
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$pagination = new Pagination();
$pagination->url = '/catalog?page=%7bpage%7d&amp;sort=name#items';
$pagination->limit = 10;
$pagination->total = 0;
checkPagination($pagination->render() === '', 'An empty result does not need pagination.');
$pagination->total = 10;
checkPagination($pagination->render() === '', 'A single page should not render controls.');

$pagination->total = 300;
$pagination->page = '2';
$original = $pagination->url;
$html = $pagination->render();
checkPagination(substr_count($html, 'href="/catalog?sort=name#items"') === 3, 'First, previous and page one must retain the sort and fragment.');
checkPagination(strpos($html, 'href="/catalog?page=3&amp;sort=name#items"') !== false, 'Next must preserve encoded separators.');
checkPagination($pagination->url === $original && $pagination->render() === $html, 'Rendering must not change its template.');

foreach (array('&', '&amp;') as $separator) {
	$pagination->url = '/list?route=product' . $separator . 'page={page}' . $separator . 'filter=red';
	$html = $pagination->render();
	checkPagination(substr_count($html, 'href="/list?route=product&amp;filter=red"') === 3, 'Remove only the page parameter.');
	checkPagination(strpos($html, '&amp;amp;') === false, 'Encoded separators must not be encoded a second time.');
}

$pagination->url = '/category/{page}?q="cotton"&style=1';
$html = $pagination->render();
checkPagination(strpos($html, 'href="/category/1?q=&quot;cotton&quot;&amp;style=1"') !== false, 'Path placeholders require a numeric first page and valid HTML.');
$pagination->url = '/items?page=%7Bpage%7D';
$pagination->page = 9;
$html = $pagination->render();
checkPagination(strpos($html, 'href="/items"') !== false, 'The first page should have no dangling question mark.');
checkPagination(strpos($html, 'rel="prev"') !== false && strpos($html, 'rel="next"') !== false, 'Expose previous and next links.');

$url = new Url('http://store.test/', 'https://store.test/');
$pagination->page = 2;
foreach (array('filter=red&page={page}', array('filter' => 'red', 'page' => '{page}')) as $args) {
	$pagination->url = $url->link('product/search', $args, true);
	$html = $pagination->render();
	$prefix = 'https://store.test/index.php?route=product/search&amp;filter=red';
	checkPagination(substr_count($html, 'href="' . $prefix . '"') === 3, 'First page must keep the secure storefront link.');
	checkPagination(strpos($html, 'href="' . $prefix . '&amp;page=3"') !== false, 'String and array arguments should generate the same search links.');
}

$pagination->url = '/items?page=%7Bpage%7D';
$cases = 0;
foreach (array(2, 3, 7, 8, 9, 23, 80) as $pages) {
	foreach (array(-1, 0, 1, 2, 3, 8, 11) as $links) {
		foreach (array(-1, 0, 1, 2, 4, 12, 80, 999) as $requested) {
			$pagination->total = ($pages - 1) * 10 + 1;
			$pagination->page = $requested;
			$pagination->num_links = $links;
			$html = $pagination->render();
			$active = max(1, min($pages, $requested));
			$context = "pages=$pages, links=$links, requested=$requested";
			preg_match_all('/>(\d+)<\//', $html, $matches);
			$numbers = array_map('intval', $matches[1]);
			checkPagination(count($numbers) === min($pages, max(1, $links)), 'Wrong window size: ' . $context);
			checkPagination($numbers === range(min($numbers), max($numbers)) && min($numbers) >= 1 && max($numbers) <= $pages, 'Invalid page range: ' . $context);
			checkPagination(substr_count($html, 'aria-current="page"') === 1 && strpos($html, 'aria-current="page">' . $active . '<') !== false, 'Incorrect active page: ' . $context);
			checkPagination((strpos($html, 'rel="prev"') !== false) === ($active > 1), 'Incorrect previous link: ' . $context);
			checkPagination((strpos($html, 'rel="next"') !== false) === ($active < $pages), 'Incorrect next link: ' . $context);
			$cases++;
		}
	}
}

$pagination->total = 11;
$pagination->page = 1;
foreach (array(0, -2) as $limit) {
	$pagination->limit = $limit;
	checkPagination(strpos($pagination->render(), 'href="/items?page=2"') !== false, 'Nonpositive limits should use the existing fallback of ten.');
}
echo "Pagination passed $cases window cases and URL checks.\n";
