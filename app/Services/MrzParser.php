<?php

namespace App\Services;

/**
 * Parses an ICAO 9303 TD3 (passport) machine-readable zone out of raw OCR text.
 */
class MrzParser
{
    /** Second line up to and including the expiry check digit; everything the form needs. */
    private const CHECKED_LENGTH = 28;

    /** Stray characters tolerated before a line. */
    private const MAX_JUNK = 4;

    public static function checkDigit(string $value): int
    {
        $weights = [7, 3, 1];
        $sum = 0;

        foreach (str_split($value) as $i => $char) {
            $v = match (true) {
                ctype_digit($char) => (int) $char,
                $char === '<' => 0,
                default => ord($char) - 55, // A=10 … Z=35
            };
            $sum += $v * $weights[$i % 3];
        }

        return $sum % 10;
    }

    /** @return array{full_name:string,passport_number:string,nationality:string,issuing_country:string,date_of_birth:?string,passport_expiry_date:?string}|null */
    public function parse(string $ocrText): ?array
    {
        $lines = $this->findLines($ocrText);
        if ($lines === null) {
            return null;
        }
        [$l1, $l2] = $lines;

        // SURNAME<<GIVEN<NAMES<<<<…: anything after the fillers is noise.
        [$surname, $given] = array_pad(explode('<<', substr($l1, 5)), 2, '');
        $name = trim(preg_replace('/\s+/', ' ', str_replace('<', ' ', $given.' '.$surname)));
        $number = substr($l2, 0, 9);

        return [
            'full_name' => $name,
            'passport_number' => rtrim($number, '<'),
            'nationality' => $this->country(substr($l2, 10, 3)),
            'issuing_country' => $this->country(substr($l1, 2, 3)),
            'date_of_birth' => $this->date($this->digits(substr($l2, 13, 6)), future: false),
            'passport_expiry_date' => $this->date($this->digits(substr($l2, 21, 6)), future: true),
        ];
    }

    /**
     * The name line and the number line below it, without stray characters the OCR saw around them.
     *
     * @return array{0:string,1:string}|null
     */
    private function findLines(string $text): ?array
    {
        $nameLine = null;
        foreach (preg_split('/\R/', strtoupper($text)) as $line) {
            $line = preg_replace('/\s+/', '', $line);
            if (strlen($line) < self::CHECKED_LENGTH || ! preg_match('/^[A-Z0-9<]+$/', $line)) {
                continue;
            }

            if ($nameLine !== null && ($numbers = $this->numberLine($line))) {
                return [$nameLine, $numbers];
            }
            if (preg_match('/^.{0,'.self::MAX_JUNK.'}?(P<.+)/', $line, $m) || preg_match('/^(P.+)/', $line, $m)) {
                $nameLine = $m[1];
            }
        }

        return null;
    }

    /** The line from the point where all three check digits (number, birth, expiry) pass; null if there is none. */
    private function numberLine(string $line): ?string
    {
        for ($start = 0; $start <= self::MAX_JUNK && strlen($line) - $start >= self::CHECKED_LENGTH; $start++) {
            $l = substr($line, $start);
            $dob = $this->digits(substr($l, 13, 6));
            $expiry = $this->digits(substr($l, 21, 6));

            if (ctype_digit($dob) && ctype_digit($expiry)
                && self::checkDigit(substr($l, 0, 9)) === (int) $this->digits($l[9])
                && self::checkDigit($dob) === (int) $this->digits($l[19])
                && self::checkDigit($expiry) === (int) $this->digits($l[27])) {
                return $l;
            }
        }

        return null;
    }

    /** OCR often reads digits as look-alike letters in numeric-only fields. */
    private function digits(string $value): string
    {
        return strtr($value, ['O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'B' => '8']);
    }

    private function country(string $code): string
    {
        // Country codes are letters only (and not covered by check digits): undo digit look-alikes.
        $code = strtr(str_replace('<', '', $code), ['0' => 'O', '1' => 'I', '5' => 'S', '8' => 'B']);

        return $code === 'D' ? 'DEU' : $code;
    }

    private function date(string $yymmdd, bool $future): ?string
    {
        if (! ctype_digit($yymmdd)) {
            return null;
        }

        $yy = (int) substr($yymmdd, 0, 2);
        // Controller ruling: date('y') rather than now(), so this works without the Laravel app booted (tests/Unit).
        $century = $future || $yy <= (int) date('y') ? 2000 : 1900;
        [$y, $m, $d] = [$century + $yy, (int) substr($yymmdd, 2, 2), (int) substr($yymmdd, 4, 2)];

        return checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }
}
