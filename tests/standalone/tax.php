<?php
// Run with php tests/standalone/tax.php. No database or storefront required.
$root = dirname(dirname(__DIR__)) . '/upload/';
require_once $root . 'system/engine/registry.php';
require_once $root . 'system/engine/model.php';
require_once $root . 'system/library/config.php';
require_once $root . 'system/library/cart/tax.php';
require_once $root . 'catalog/model/extension/shipping/flat.php';
define('DB_PREFIX', 'fixture_');

function checkTax($actual, $expected, $message) {
	if (abs($actual - $expected) > 0.000001) {
		throw new RuntimeException($message . ' Expected ' . $expected . ', got ' . $actual);
	}
}

function rateRow($id, $type, $rate, $class_id = 9) {
	return array(
		'tax_class_id' => $class_id,
		'tax_rate_id'  => $id,
		'name'         => 'Rule ' . $id,
		'rate'         => $rate,
		'type'         => $type,
		'priority'     => 0
	);
}

class TaxFixtureDatabase {
	public $rules = array();
	public $fail = false;

	public function query($sql) {
		if ($this->fail) {
			throw new RuntimeException('Fixture unavailable');
		}

		if (strpos($sql, 'SELECT * FROM fixture_zone_to_geo_zone') === 0) {
			return (object)array('num_rows' => 1);
		}

		if (strpos($sql, 'fixture_tax_rule') === false || !preg_match("/tr1.based = '(shipping|payment|store)'/", $sql, $basis) ||
			!preg_match("/z2gz.country_id = '([0-9]+)'/", $sql, $country) || !preg_match("/OR z2gz.zone_id = '([0-9]+)'/", $sql, $zone)) {
			throw new RuntimeException('Unexpected fixture query');
		}

		$key = $basis[1] . '/' . $country[1] . '/' . $zone[1];

		return (object)array('rows' => isset($this->rules[$key]) ? $this->rules[$key] : array());
	}
}

class TaxFixtureView {
	public function language($name) {
	}

	public function get($key) {
		return $key;
	}

	public function format($value, $currency) {
		return number_format($value, 2, '.', '');
	}
}

$db = new TaxFixtureDatabase();
$db->rules['shipping/1/10'] = array(rateRow(1, 'P', 20), rateRow(2, 'F', 7, 11));
$db->rules['shipping/1/20'] = array(rateRow(3, 'P', 5), rateRow(3, 'P', 5));
$db->rules['payment/1/10'] = array(rateRow(4, 'F', 1));
$db->rules['store/1/10'] = array(rateRow(5, 'P', 2));

$config = new Config();
$config->set('config_customer_group_id', 1);
$config->set('config_tax', true);
$config->set('shipping_flat_cost', 100);
$config->set('shipping_flat_tax_class_id', 9);
$config->set('shipping_flat_geo_zone_id', 0);
$registry = new Registry();
$registry->set('config', $config);
$registry->set('db', $db);
$registry->set('load', new TaxFixtureView());
$registry->set('language', new TaxFixtureView());
$registry->set('currency', new TaxFixtureView());
$registry->set('session', (object)array('data' => array('currency' => 'TEST')));
$tax = new Cart\Tax($registry);
$registry->set('tax', $tax);
$flat = new ModelExtensionShippingFlat($registry);

// Startup loads the session addresses. The quote controller then replaces
// just the shipping address, on the very same Tax instance.
$tax->setShippingAddress(1, 10);
$tax->setPaymentAddress(1, 10);
$tax->setStoreAddress(1, 10);
checkTax($tax->calculate(100, 9), 123, 'Initial total.');
checkTax($tax->getTax(50, 11), 7, 'Initial second class.');

$tax->setShippingAddress(1, 20);
$quote = $flat->getQuote(array('country_id' => 1, 'zone_id' => 20));
checkTax($quote['quote']['flat']['text'], 108, 'Flat quote after a change of shipping zone.');
checkTax($tax->getTax(50, 11), 0, 'Previous tax class no longer applies.');
checkTax($tax->getTax(50, 9), 4.5, 'Current taxes only.');
checkTax($tax->calculate(50, 9, 'F'), 51, 'Fixed taxes only.');
checkTax($tax->calculate(50, 9, 'P'), 53.5, 'Percentage taxes only.');
checkTax($tax->calculate(50, 9, false), 50, 'Display before tax.');

$tax->setPaymentAddress(2, 10);
checkTax($tax->calculate(100, 9), 107, 'Empty new payment zone drops its old rate.');
$tax->setStoreAddress(1, 0);
checkTax($tax->calculate(100, 9), 105, 'Empty new store zone drops its old rate.');
$tax->setShippingAddress(1, 20);
checkTax($tax->calculate(100, 9), 105, 'Repeating an address cannot duplicate a rate.');

$db->rules['payment/2/30'] = array(rateRow(3, 'P', 5));
$tax->setPaymentAddress(2, 30);
checkTax($tax->calculate(100, 9), 105, 'One rate shared across two addresses counts once.');
$tax->setShippingAddress(2, 30);
checkTax($tax->calculate(100, 9), 105, 'Shared rate still applies to payment.');

$db->fail = true;
try {
	$tax->setPaymentAddress(2, 0);
	throw new RuntimeException('Expected a failed rate lookup.');
} catch (RuntimeException $error) {
	if ($error->getMessage() !== 'Fixture unavailable') {
		throw $error;
	}
}
$db->fail = false;
checkTax($tax->calculate(100, 9), 105, 'Failed lookup preserves the last complete result.');
$tax->unsetRates();
$tax->setShippingAddress(2, 30);
checkTax($tax->getTax(100, 9), 0, 'A full reset clears all address sources.');

echo "Tax checks passed for flat quotes and address changes.\n";
