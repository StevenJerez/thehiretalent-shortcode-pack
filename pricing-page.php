<?php
/**
 * Pricing page pieces: [pricing_page part="..."]
 *
 * Prints the default (server-side) state of the credits calculator and of the
 * Unlimited "How you pay" rows, plus the sentences that quote prices, for the
 * /pricing/ page. Prices are read from the plugin's own tables: BundleData in
 * js/bundle-widget.js and pricingData in js/pricing-widget.js. There is no
 * second copy of the price list: change a price in those files and the page
 * follows.
 *
 * Parts:
 *   data    hidden element with both tables for the page script (#fx-data)
 *   tiers   credit bundle rows (Essential selected, smallest bundle checked)
 *   sum     summary of the selected bundle
 *   sizes   <option> list of company sizes
 *   rows    "How you pay" rows for the first company size
 *   text    one sentence that quotes prices: key="entry|essRange|advRange|even|faqCost|faqEven"
 */

if (!defined('ABSPATH')) exit;

/** Read an object literal ("const NAME = {...};") from one of the plugin's JS files. */
function tht_pp_js_table($file, $name) {
    $path = plugin_dir_path(__FILE__) . 'js/' . $file;
    if (!is_readable($path)) return null;
    if (!preg_match('/\b' . preg_quote($name, '/') . '\s*=\s*(\{.*?\})\s*;/s', file_get_contents($path), $m)) return null;
    // bare keys -> quoted keys, so the literal is valid JSON
    $json = preg_replace('/([{,]\s*)([A-Za-z_]\w*)\s*:/', '$1"$2":', $m[1]);
    $data = json_decode($json, true);
    return is_array($data) && $data ? $data : null;
}

/** Both price tables, or null when one cannot be read. */
function tht_pp_data() {
    static $d = false;
    if ($d === false) {
        $pr = tht_pp_js_table('pricing-widget.js', 'pricingData');
        $bd = tht_pp_js_table('bundle-widget.js', 'BundleData');
        $d = ($pr && $bd) ? array('pr' => $pr, 'bd' => $bd) : null;
    }
    return $d;
}

function tht_pp_usd($n) { return '$' . number_format((float) $n); }
function tht_pp_num($n) { return number_format((float) $n); }

/** Bundle sizes sold for a credit type, smallest first. */
function tht_pp_tiers($bd, $type) {
    $t = array();
    foreach ($bd as $qty => $p) if (isset($p[$type]) && $p[$type] !== null) $t[] = (int) $qty;
    sort($t, SORT_NUMERIC);
    return $t;
}

function tht_pp_range($bd, $type) {
    $p = array();
    foreach (tht_pp_tiers($bd, $type) as $q) $p[] = $bd[$q][$type];
    return tht_pp_usd(min($p)) . ' to ' . tht_pp_usd(max($p)) . ' per credit';
}

function tht_pp_text($d, $key) {
    $bd = $d['bd']; $pr = $d['pr'];
    $e = tht_pp_tiers($bd, 'skill'); $a = tht_pp_tiers($bd, 'inDepth');
    $first = reset($pr); $unl = $first['annually'];
    $e0 = $e[0]; $eN = $e[count($e) - 1]; $a0 = $a[0]; $aN = $a[count($a) - 1];
    // smallest Essential bundle that costs more than a year of Unlimited
    $over = $eN;
    foreach ($e as $q) if ($q * $bd[$q]['skill'] > $unl) { $over = $q; break; }
    switch ($key) {
        case 'entry':
            return $e0 . ' credits for ' . tht_pp_usd($e0 * $bd[$e0]['skill']) . '.';
        case 'essRange':
            return tht_pp_range($bd, 'skill');
        case 'advRange':
            return tht_pp_range($bd, 'inDepth');
        case 'even':
            return tht_pp_num($over) . ' Essential credits cost <b>' . tht_pp_usd($over * $bd[$over]['skill']) . '</b>. The Unlimited plan starts at <b>' . tht_pp_usd($unl) . ' a year</b> for teams of up to 25, with unlimited assessments and every feature.';
        case 'faqCost':
            return 'Essential credits cost ' . tht_pp_usd($bd[$e0]['skill']) . ' each in a bundle of ' . tht_pp_num($e0) . ' and go down to ' . tht_pp_usd($bd[$eN]['skill']) . ' each in a bundle of ' . tht_pp_num($eN)
                . '. Advanced credits cost ' . tht_pp_usd($bd[$a0]['inDepth']) . ' each in a bundle of ' . tht_pp_num($a0) . ' and go down to ' . tht_pp_usd($bd[$aN]['inDepth']) . ' each in a bundle of ' . tht_pp_num($aN)
                . '. Most assessments use one credit per candidate.';
        case 'faqEven':
            return 'Credits fit occasional hiring. A bundle of ' . tht_pp_num($over) . ' Essential credits costs ' . tht_pp_usd($over * $bd[$over]['skill']) . ', while the Unlimited plan starts at ' . tht_pp_usd($unl)
                . ' a year for teams of up to 25 and adds unlimited assessments, job posts on 100+ job boards, reference checking and one-way interviews. Unlimited is priced by company size.';
    }
    return '';
}

/** One "How you pay" row. Same markup as row() in the page script. */
function tht_pp_row($cycle, $checked, $disabled, $title, $price, $sub, $sub_class = '') {
    return '<button type="button" class="fxb-row" role="radio" data-cycle="' . esc_attr($cycle) . '" aria-checked="' . ($checked ? 'true' : 'false') . '"'
        . ($disabled ? ' aria-disabled="true"' : '') . '><span class="fx-dot"></span><span class="fxb-t">' . esc_html($title) . '</span>'
        . '<span class="fxb-p">' . $price . '</span><span class="fxb-s' . esc_attr($sub_class) . '">' . esc_html($sub) . '</span></button>';
}

function tht_pricing_page_shortcode($atts) {
    $atts = shortcode_atts(array('part' => '', 'key' => ''), $atts, 'pricing_page');
    $d = tht_pp_data();
    if (!$d) return '<!-- pricing_page: price tables not readable -->';
    $bd = $d['bd']; $pr = $d['pr'];

    switch ($atts['part']) {
        case 'data':
            return '<div id="fx-data" hidden data-d="' . esc_attr(wp_json_encode($d)) . '"></div>';

        case 'tiers':
            $html = ''; $ts = tht_pp_tiers($bd, 'skill');
            foreach ($ts as $i => $q) {
                $p = $bd[$q]['skill'];
                $html .= '<button type="button" class="fx-tier' . ($i > 3 ? ' fx-extra' : '') . '" role="radio" data-q="' . $q . '" aria-checked="' . ($i === 0 ? 'true' : 'false') . '">'
                    . '<span class="fx-dot"></span><span class="fx-tq">' . tht_pp_num($q) . ' credits' . ($i === 0 ? '<span class="fx-pop">Most popular</span>' : '') . '</span>'
                    . '<span class="fx-te">' . tht_pp_usd($p) . ' each</span><span class="fx-tt">' . tht_pp_usd($q * $p) . '</span></button>';
            }
            return $html;

        case 'sum':
            $ts = tht_pp_tiers($bd, 'skill'); $q = $ts[0]; $p = $bd[$q]['skill'];
            return '<span class="fx-sum-l">' . tht_pp_num($q) . ' Essential credits</span><span class="fx-sum-p">' . tht_pp_usd($q * $p) . '</span>'
                . '<span class="fx-sum-s">' . tht_pp_usd($p) . ' per credit · one payment, no subscription</span>';

        case 'sizes':
            $html = '';
            foreach ($pr as $k => $v) $html .= '<option value="' . esc_attr($k) . '">' . esc_html(str_replace('-', ' - ', $k)) . ' employees</option>';
            return $html;

        case 'rows':
            reset($pr); $k = key($pr); $t = current($pr);
            if (!is_numeric($t['annually'])) return '';
            // Monthly is not sold below 51 employees.
            $small = ($k === '1-25' || $k === '26-50');
            return ($small
                    ? tht_pp_row('monthly', false, true, 'Monthly', '<small>Not available</small>', 'Available from 51 employees')
                    : tht_pp_row('monthly', false, false, 'Monthly', tht_pp_usd($t['monthly']) . '<small> /month</small>', ''))
                . tht_pp_row('annually', true, false, 'Annually', tht_pp_usd($t['annually']) . '<small> /year</small>', 'Save ' . tht_pp_usd($t['monthly'] * 12 - $t['annually']), ' fxb-save');

        case 'text':
            return tht_pp_text($d, $atts['key']);
    }
    return '';
}
add_shortcode('pricing_page', 'tht_pricing_page_shortcode');
