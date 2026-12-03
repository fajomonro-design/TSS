<?php
// Ce fichier est inclus uniquement dans la page de veille.
function titresTennis(): array
{
    $cache = sys_get_temp_dir() . '/club-soupplets-rss-v1.json';
    $ancien = is_file($cache) ? json_decode((string) @file_get_contents($cache), true) : [];
    if (!is_array($ancien)) { $ancien = []; }
    if ($ancien && filemtime($cache) > time() - 900) { return $ancien; }
    $options = stream_context_create(['http' => [
        'timeout' => 3, 'follow_location' => 0, 'user_agent' => 'TennisClubSaintSoupplets/1.0',
    ]]);
    $xml = @file_get_contents('https://www.lequipe.fr/rss/actu_rss_Tennis.xml', false, $options, 0, 1000001);
    if (!$xml || strlen($xml) > 1000000 || stripos($xml, '<!DOCTYPE') !== false
        || !function_exists('simplexml_load_string')) { return $ancien; }
    $flux = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
    $titres = [];
    foreach ($flux->channel->item ?? [] as $item) {
        $url = trim((string) $item->link);
        $titre = trim((string) $item->title);
        if ($titre !== '' && parse_url($url, PHP_URL_SCHEME) === 'https'
            && in_array(parse_url($url, PHP_URL_HOST), ['www.lequipe.fr', 'lequipe.fr'], true)) {
            $titres[] = ['titre' => $titre, 'url' => $url];
        }
        if (count($titres) === 8) { break; }
    }
    if (!$titres) { return $ancien; }
    $temp = tempnam(sys_get_temp_dir(), 'tennis-rss-');
    if ($temp !== false) {
        if (file_put_contents($temp, json_encode($titres, JSON_INVALID_UTF8_SUBSTITUTE)) !== false) {
            rename($temp, $cache);
        } else { unlink($temp); }
    }
    return $titres;
}
$titres = titresTennis();
?>
<?php if ($titres): ?>
    <ul class="liste-veille">
    <?php foreach ($titres as $entree): ?>
        <li><a href="<?= htmlspecialchars($entree['url']) ?>"><?= htmlspecialchars($entree['titre']) ?></a></li>
    <?php endforeach; ?>
    </ul>
<?php else: ?><p>Le fil est momentanément indisponible.</p><?php endif; ?>
<p><a href="https://www.lequipe.fr/Tennis/">Consulter le tennis sur L’Équipe</a></p>
