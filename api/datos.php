<?php
// Endpoint propio: la web lo consulta en cada carga (api/datos).
// La clave de Glissandoo vive SOLO en el servidor, en la variable de
// entorno GLISSANDOO_API_KEY. Nunca va en la página.
// Devuelve actuaciones, composiciones y las 3 publicaciones de
// Instagram más recientes. Instagram se sirve desde instagram.json
// (junto a este archivo), refrescado en el servidor; sin claves en la web.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$key = getenv('GLISSANDOO_API_KEY');
if (!$key) { $f = __DIR__ . '/../../privado/clave-glissandoo.txt'; if (is_readable($f)) $key = trim(file_get_contents($f)); }
if (!$key) { http_response_code(500); echo '{"error":"sin clave"}'; exit; }
$group = 'bWySUoWhN24mDIH6MpuF';
$api = 'https://api.glissandoo.com/v1';

function pedir($url, $key) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Accept: application/json'],
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($code !== 200) return null;
    return json_decode($res, true);
}
function paginar($path, $params, $api, $key) {
    $out = []; $cursor = null;
    do {
        $p = array_merge($params, ['limit' => 100]);
        if ($cursor) $p['cursor'] = $cursor;
        $d = pedir($api . $path . '?' . http_build_query($p), $key);
        if ($d === null) return null;
        $out = array_merge($out, $d['data'] ?? []);
        $cursor = $d['pagination']['nextCursor'] ?? null;
        $more = $d['pagination']['hasMore'] ?? false;
    } while ($more && $cursor);
    return $out;
}
function titulo_publico($t) {
    $t = mb_convert_case(trim($t), MB_CASE_TITLE, 'UTF-8');
    return str_replace(['De ', 'La ', 'Benefico', 'Asi ', 'Iglesia San José Obrero'],
                       ['de ', 'la ', 'Benéfico', 'Así ', 'San José Obrero'], $t);
}
$autores = [
    'javier cebrero' => 'Francisco Javier Cebrero Arias',
    'javier cebrero arias' => 'Francisco Javier Cebrero Arias',
    'fco. javier cebrero arias' => 'Francisco Javier Cebrero Arias',
    'j.m. mena hervás' => 'José Manuel Mena Hervás',
    'ignacio j. garcía' => 'Ignacio García Pérez',
    'ignació j. garcía' => 'Ignacio García Pérez',
    'amodeo ojeda' => 'Antonio Amodeo Ojeda',
    'antonio amodeo' => 'Antonio Amodeo Ojeda',
    'raúl delgado perea' => 'Raúl Delgado Perera',
];

$ahora = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$eventos = paginar("/groups/$group/events", [
    'type' => 'performance',
    'startDate' => $ahora->format('Y-m-d\TH:i:s\Z'),
    'endDate' => $ahora->modify('+365 days')->format('Y-m-d\TH:i:s\Z'),
    'sort' => 'datetime', 'direction' => 'asc',
], $api, $key);
$obras = paginar("/groups/$group/repertoire", ['sort' => 'title', 'direction' => 'asc'], $api, $key);
if ($eventos === null || $obras === null) { http_response_code(502); echo '{"error":"api"}'; exit; }

$actuaciones = [];
foreach ($eventos as $e) {
    if (!empty($e['cancelledAt'])) continue;
    $actuaciones[] = [
        'titulo' => titulo_publico($e['title'] ?? ''),
        'inicio' => $e['datetime'] ?? null,
        'fin' => $e['datetimeEnd'] ?? null,
        'lugar' => trim(str_replace(', España', '', $e['locality'] ?? '')),
    ];
}
$composiciones = [];
foreach ($obras as $o) {
    $titulo = trim($o['title'] ?? '');
    $autor = trim($o['composer'] ?? '');
    $composiciones[] = [
        'titulo' => mb_strtolower($titulo) === 'protégenos señor' ? 'Protégenos Señor' : $titulo,
        'autor' => $autores[mb_strtolower($autor)] ?? $autor,
        'etiquetas' => $o['tags'] ?? [],
    ];
}
$instagram = [];
$semilla = __DIR__ . '/instagram.json';
if (is_readable($semilla)) {
    $leido = json_decode(file_get_contents($semilla), true);
    if (is_array($leido)) $instagram = array_slice($leido, 0, 3);
}
echo json_encode([
    'actualizado' => $ahora->format('Y-m-d\TH:i:s\Z'),
    'actuaciones' => $actuaciones,
    'composiciones' => $composiciones,
    'instagram' => $instagram,
], JSON_UNESCAPED_UNICODE);
