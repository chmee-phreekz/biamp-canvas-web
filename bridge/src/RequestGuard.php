<?php
/**
 * Schutz vor fremden Webseiten: Es gibt kein Passwort, deshalb dürfen Änderungen nur von
 * den eigenen Seiten kommen. Sonst könnte jede Internetseite, die jemand im selben Netz
 * öffnet, im Hintergrund Einstellungen ändern oder den Tesira bedienen.
 */
class RequestGuard
{
    /** Gehört die Origin-Angabe des Browsers zu einem der Hosts (mit oder ohne Port)? */
    public static function sameHost($origin, array $hosts)
    {
        $from = parse_url($origin, PHP_URL_HOST);
        if (!is_string($from) || $from === '') {
            return false;
        }
        foreach ($hosts as $host) {
            $to = parse_url('http://' . trim($host), PHP_URL_HOST);
            if (is_string($to) && strcasecmp($from, $to) === 0) {
                return true;
            }
        }
        return false;
    }

    /** Darf die laufende Web-Anfrage etwas ändern? Ohne Origin (alte Browser, curl) erlaubt. */
    public static function allowsWrite()
    {
        if (empty($_SERVER['HTTP_ORIGIN'])) {
            return true;
        }
        $hosts = [];
        foreach (['HTTP_HOST', 'HTTP_X_FORWARDED_HOST'] as $k) {
            if (!empty($_SERVER[$k])) {
                $hosts = array_merge($hosts, explode(',', $_SERVER[$k]));
            }
        }
        return self::sameHost($_SERVER['HTTP_ORIGIN'], $hosts);
    }
}
