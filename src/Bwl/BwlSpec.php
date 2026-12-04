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
        $out[] = '';
        $out[] = 'Server steps (TEST data only): '.Bwl::verbs()['server']['form'];
        foreach (Bwl::serverOps() as $op => $o) {
            $out[] = '- server '.$op.': '.$o['says'];
        }
        // The product's party actions for `server act` (2026-12-04), each with its own full description.
        if (Bwl::actions() !== []) {
            $out[] = '';
            $out[] = 'Actions for server act (another party does their part):';
            foreach (Bwl::actions() as $name => $says) {
                $out[] = '- '.$name.': '.$says;
            }
        }
        $out[] = '';
        $out[] = 'Expectations, '.Bwl::verbs()['expect']['form'].': '.Bwl::verbs()['expect']['says'];
        foreach (Bwl::expectations() as $e) {
            $out[] = '- '.$e['form'].' ('.$e['engine'].'): '.$e['says'];
        }
        $out[] = '';
        $out[] = 'Rules: start from the check\'s start state (make it with server make, or read the names you are given), act as each person with as, '
            .'and end every expectation of the check with an expect line. Never use CSS, XPath or ids from the page source. Never upload anything but a test: document. '
            .'Payment pages leave the product: pay with server pay, never by typing card numbers.';

        return implode("\n", $out);
    }
}
