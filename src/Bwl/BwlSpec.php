<?php

namespace Shirahcan\QaKit\Bwl;

/**
 * The BWL description a model is taught when it writes a walk (the `{{spec}}` of ai-service's shared walk task).
 * Derived from `resources/bwl/verbs.json` every time, never restated, so a new verb reaches the model with no edit here.
 */
final class BwlSpec
{
    public static function text(): string
    {
        $d = Bwl::definition();
        $out = [(string) $d['about'], '', 'Steps (one per line; # starts a comment):'];
        foreach (Bwl::verbs() as $verb => $v) {
            if ($verb === 'server' || $verb === 'expect') {
                continue;
            }
            $out[] = '- '.$v['form'].': '.$v['says'];
        }
        $out[] = '';
        $out[] = 'Roles a target can have: '.implode(', ', Bwl::roles()).'. A name is the words a person sees or a screen reader announces (a button\'s text, a field\'s label).';
        // v0.54.0 (owner 2026-12-08): a step for some screen sizes only.
        $sizes = [];
        $widths = BwlParser::VIEWPORTS;
        $names = array_keys($widths);
        foreach ($names as $i => $name) {
            $sizes[] = $name.' '.(isset($names[$i + 1]) ? ($widths[$name] === 0 ? 'below '.$widths[$names[$i + 1]] : $widths[$name].'-'.($widths[$names[$i + 1]] - 1)).' px' : $widths[$name].' px and up');
        }
        $out[] = 'Screen sizes: end any step with [on xs,sm] to take it only on those sizes; on any other it is skipped and the walk carries on ('
            .implode(', ', $sizes).'). Use it only where the page really differs (a phone\'s "Menu" button, a list a phone does not open by itself); '
            .'a step every size takes the same way needs no tag. A walk on the server has no screen, so it skips a tagged step.';
        $out[] = '';
        $out[] = 'Server steps (TEST data only): '.Bwl::verbs()['server']['form'];
        foreach (Bwl::serverOps() as $op => $o) {
            $out[] = '- server '.$op.': '.$o['says'];
        }
        // v0.35.0: the product's registered resources, described in full so the writer picks one (owner 2026-11-25).
        $resources = function_exists('app') && app()->bound(\Shirahcan\QaKit\Walk\WalkResourceRegistry::class)
            ? app(\Shirahcan\QaKit\Walk\WalkResourceRegistry::class)->text() : '';
        if ($resources !== '') {
            $out[] = '';
            $out[] = $resources;
        }
        $out[] = '';
        $out[] = 'Expectations, '.Bwl::verbs()['expect']['form'].': '.Bwl::verbs()['expect']['says'];
        foreach (Bwl::expectations() as $e) {
            $out[] = '- '.$e['form'].' ('.$e['engine'].'): '.$e['says'];
        }
        $out[] = '';
        $out[] = 'Rules: start from the check\'s start state (make it with server make, or read the names you are given), act as each person with as, '
            .'and end every expectation of the check with an expect line. Never use CSS, XPath or ids from the page source. Never upload anything but a test document: a file the walk made with server make file ... as=x (then = {x} or field={x}) whenever what the document SAYS matters, a test: specimen otherwise. '
            .'Payment pages leave the product: never type card numbers. Moving something with steps to a later step (server advance, or server make ... state=) already does every step before it as its real person, a payment step included: never advance to the payment, server pay, then advance again. '
            .'Use server pay only when HOW it is paid matters to the check (instalments, a coupon, a declining card), when the payment is not a journey step (a verdict, a subscription, a top-up, a balance), or when the walk advanced with the payment deliberately left unpaid. '
            .'Something a queued job brings to the page (a draft, an export) is waited for with wait_for ... within=, never a delay.';

        return implode("\n", $out);
    }
}
