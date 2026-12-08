<?php

class DataRepository {
    
    // ADATBÁZIS CSATLAKOZÁSI ADATOK 
    private string $dbHost = '127.0.0.1';
    private string $dbName = 'restaurant_db';
    private string $dbUser = 'root';
    private string $dbPass = '';

    // INGYENES GOOGLE GEMINI API KULCS (https://aistudio.google.com/apikey)
   private string $geminiApiKey = '';

private string $geminiApiKey = '';

    private int $osszesAsztal = 20;

    private PDO $pdo;

    public function __construct() {
        $envKey = getenv('GEMINI_API_KEY') ?: ($_ENV['GEMINI_API_KEY'] ?? '');
        if ($envKey !== '') {
            $this->geminiApiKey = $envKey;
        } else {
            $localConfig = __DIR__ . '/config.local.php';
            if (file_exists($localConfig)) {
                $cfg = require $localConfig;
                $this->geminiApiKey = (string)($cfg['gemini_api_key'] ?? '');
            }
        }

        $dsn = "mysql:host={$this->dbHost};dbname={$this->dbName};charset=utf8mb4";
        $this->pdo = new PDO($dsn, $this->dbUser, $this->dbPass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    // 1. ÉTELEK 
    public function getEtelek(): array {
        $sql = "SELECT 
                    d.id,
                    d.name AS nev,
                    c.name AS kategoria,
                    d.category_id,
                    CAST(d.price AS UNSIGNED) AS ar,
                    d.description AS leiras,
                    d.image_url AS kep_url,
                    d.dietary_tags AS dietas_cimkek,
                    d.is_available AS elerheto,
                    GROUP_CONCAT(a.code SEPARATOR ', ') AS allergenek
                FROM dishes d
                INNER JOIN categories c ON d.category_id = c.id
                LEFT JOIN dish_allergens da ON d.id = da.dish_id
                LEFT JOIN allergens a ON da.allergen_id = a.id
                WHERE d.is_available = 1
                GROUP BY d.id
                ORDER BY c.sort_order ASC, d.id ASC";
        return $this->pdo->query($sql)->fetchAll();
    }

    public function getKategoriak(): array {
        return $this->pdo->query("SELECT id, name AS nev, sort_order FROM categories ORDER BY sort_order ASC")->fetchAll();
    }

    public function addEtel(array $input): array {
        $nev         = trim($input['food_name'] ?? $input['nev'] ?? '');
        $kategoria   = trim($input['category'] ?? $input['kategoria'] ?? 'Főételek');
        $ar          = (float)($input['price'] ?? $input['ar'] ?? 0);
        $leiras      = trim($input['description'] ?? $input['leiras'] ?? '');
        $imageUrl    = trim($input['image_url'] ?? '') ?: null;
        $dietaryTags = trim($input['dietary_tags'] ?? '') ?: null;
        $elerheto    = isset($input['available']) ? (bool)$input['available'] : true;

        $categoryId = $this->resolveCategoryId($kategoria);

        $stmt = $this->pdo->prepare("
            INSERT INTO dishes (category_id, name, description, price, image_url, dietary_tags, is_available) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$categoryId, $nev, $leiras, $ar, $imageUrl, $dietaryTags, $elerheto ? 1 : 0]);

        return [
            'id'          => (int)$this->pdo->lastInsertId(),
            'category_id' => $categoryId,
            'nev'         => $nev,
            'kategoria'   => $kategoria,
            'ar'          => (int)$ar,
            'leiras'      => $leiras,
            'elerheto'    => $elerheto,
        ];
    }

    private function resolveCategoryId(string|int $categoryInput): int {
        if (is_numeric($categoryInput)) {
            return (int)$categoryInput;
        }

        $stmt = $this->pdo->prepare("SELECT id FROM categories WHERE name = ? LIMIT 1");
        $stmt->execute([$categoryInput]);
        $existingId = $stmt->fetchColumn();

        if ($existingId) {
            return (int)$existingId;
        }

        $maxOrder = (int)$this->pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM categories")->fetchColumn();
        $insert = $this->pdo->prepare("INSERT INTO categories (name, sort_order) VALUES (?, ?)");
        $insert->execute([$categoryInput, $maxOrder + 1]);
        return (int)$this->pdo->lastInsertId();
    }

    // 2. FOGLALÁSOK (opcionális státusz és dátum szűréssel)
    public function getFoglalasok(?string $status = null, ?string $datum = null): array {
        $conditions = [];
        $params = [];

        if ($status !== null && trim($status) !== '') {
            $normalizedStatus = match (mb_strtolower(trim($status))) {
                'függőben', 'fuggoben', 'pending' => 'pending',
                'visszaigazolva', 'confirmed'    => 'confirmed',
                'lemondva', 'elutasítva', 'cancelled' => 'cancelled',
                default => trim($status),
            };
            $conditions[] = 'status = ?';
            $params[] = $normalizedStatus;
        }

        if ($datum !== null && trim($datum) !== '') {
            $conditions[] = 'reservation_date = ?';
            $params[] = trim($datum);
        }

        $whereClause = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $sql = "SELECT 
                    id,
                    user_id,
                    guest_name AS vendeg_nev,
                    guest_email AS email,
                    guest_phone AS telefon,
                    reservation_date AS datum,
                    TIME_FORMAT(reservation_time, '%H:%i') AS idopont,
                    guests_count AS vendegek_szama,
                    notes AS megjegyzes,
                    CASE status
                        WHEN 'pending'   THEN 'Függőben'
                        WHEN 'confirmed' THEN 'Visszaigazolva'
                        WHEN 'cancelled' THEN 'Lemondva'
                        ELSE status
                    END AS allapot,
                    status AS status_raw
                FROM reservations 
                {$whereClause}
                ORDER BY reservation_date DESC, reservation_time ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function addFoglalas(array $input): array {
        $vendegNev  = trim($input['guest_name'] ?? $input['vendeg_nev'] ?? '');
        $email      = trim($input['email'] ?? $input['guest_email'] ?? '');
        $telefon    = trim($input['phone'] ?? $input['guest_phone'] ?? $input['telefon'] ?? 'Nincs megadva');
        $datum      = trim($input['date'] ?? $input['datum'] ?? '');
        $idopont    = trim($input['time'] ?? $input['idopont'] ?? '');
        $letszam    = (int)($input['guests'] ?? $input['vendegek_szama'] ?? 2);
        $megjegyzes = trim($input['note'] ?? $input['notes'] ?? $input['megjegyzes'] ?? '');

        // Dátum formátum és múltbeli dátum ellenőrzése, csak a jövőbeli dátumokra engedélyezett foglalás
        $parsedDate = DateTime::createFromFormat('Y-m-d', $datum);
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $datum) {
            throw new InvalidArgumentException('Érvénytelen dátumformátum! A helyes formátum: ÉÉÉÉ-HH-NN.');
        }

        if ($datum < date('Y-m-d')) {
            throw new InvalidArgumentException('Múltbeli dátumra nem lehet asztalt foglalni!');
        }

        // Szabad asztalkapacitás ellenőrzése 
        $kapacitasStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM reservations 
            WHERE reservation_date = ? 
              AND TIME_FORMAT(reservation_time, '%H:%i') = TIME_FORMAT(?, '%H:%i')
              AND status != 'cancelled'
        ");
        $kapacitasStmt->execute([$datum, $idopont]);
        $foglaltAsztalok = (int)$kapacitasStmt->fetchColumn();

        if ($foglaltAsztalok >= $this->osszesAsztal) {
            throw new InvalidArgumentException('Sajnos erre a dátumra és időpontra már minden asztalunk foglalt!');
        }

        $userStmt = $this->pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $userStmt->execute([$email]);
        $userId = $userStmt->fetchColumn() ?: null;

        $stmt = $this->pdo->prepare("
            INSERT INTO reservations 
                (user_id, guest_name, guest_email, guest_phone, reservation_date, reservation_time, guests_count, notes, status) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([$userId, $vendegNev, $email, $telefon, $datum, $idopont, $letszam, $megjegyzes ?: null]);

        return [
            'id'             => (int)$this->pdo->lastInsertId(),
            'user_id'        => $userId ? (int)$userId : null,
            'vendeg_nev'     => $vendegNev,
            'email'          => $email,
            'telefon'        => $telefon,
            'datum'          => $datum,
            'idopont'        => $idopont,
            'vendegek_szama' => $letszam,
            'megjegyzes'     => $megjegyzes,
            'allapot'        => 'Függőben',
        ];
    }

    public function updateFoglalasStatus(int $id, string $allapot): bool {
        $enumStatus = match (mb_strtolower(trim($allapot))) {
            'visszaigazolva', 'confirmed' => 'confirmed',
            'lemondva', 'elutasítva', 'cancelled' => 'cancelled',
            default => 'pending',
        };

        $stmt = $this->pdo->prepare("UPDATE reservations SET status = ? WHERE id = ?");
        $stmt->execute([$enumStatus, $id]);

        if ($stmt->rowCount() > 0) {
            return true;
        }
        $check = $this->pdo->prepare("SELECT 1 FROM reservations WHERE id = ?");
        $check->execute([$id]);
        return (bool)$check->fetchColumn();
    }

    // 3. FELHASZNÁLÓ REGISZTRÁCIÓ ÉS HITELESÍTÉS 
    public function registerUser(string $name, string $email, string $plainPassword, ?string $phone = null): array {
        $check = $this->pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $check->execute([$email]);
        if ($check->fetchColumn()) {
            throw new RuntimeException('Ez az e-mail cím már regisztrálva van!');
        }

        $passwordHash = password_hash($plainPassword, PASSWORD_DEFAULT);

        $stmt = $this->pdo->prepare("
            INSERT INTO users (name, email, password_hash, password_salt, phone, role) 
            VALUES (?, ?, ?, '', ?, 1)
        ");
        $stmt->execute([$name, $email, $passwordHash, $phone]);

        return [
            'id'         => (int)$this->pdo->lastInsertId(),
            'name'       => $name,
            'email'      => $email,
            'phone'      => $phone,
            'role'       => 'guest',
            'role_level' => 1,
        ];
    }

    public function authenticateUser(string $email, string $password): ?array {
        $stmt = $this->pdo->prepare("
            SELECT id, name, email, password_hash, phone, role 
            FROM users 
            WHERE email = ? 
            LIMIT 1
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return null;
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $update = $this->pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $update->execute([$newHash, $user['id']]);
        }

        $roleName = ((int)$user['role'] === 7) ? 'admin' : 'guest';

        return [
            'id'         => (int)$user['id'],
            'name'       => $user['name'],
            'email'      => $user['email'],
            'phone'      => $user['phone'],
            'role'       => $roleName,
            'role_level' => (int)$user['role'],
        ];
    }

    // 4. STATISZTIKÁK
    public function getStatisztikak(): array {
        $maiFoglalasok = (int)$this->pdo->query("
            SELECT COUNT(*) FROM reservations 
            WHERE reservation_date = CURDATE() AND status != 'cancelled'
        ")->fetchColumn();

        $osszesAktivFoglalas = (int)$this->pdo->query("
            SELECT COUNT(*) FROM reservations WHERE status != 'cancelled'
        ")->fetchColumn();

        $etlaponEtelek = (int)$this->pdo->query("
            SELECT COUNT(*) FROM dishes WHERE is_available = 1
        ")->fetchColumn();

        return [
            'maiFoglalasok'   => $maiFoglalasok > 0 ? $maiFoglalasok : $osszesAktivFoglalas,
            'szabadAsztalok'  => max(0, $this->osszesAsztal - $maiFoglalasok),
            'etlaponEtelek'   => $etlaponEtelek,
        ];
    }

    // 5. AI ÉTELAJÁNLÓ - GEMINI-AI 
    public function getAiAjanlas(string $igeny, array $kizartAllergenek = [], ?int $maxAr = null): array {
        $etelek = $this->getEtelek();

        if (empty($etelek)) {
            return [
                'forras'   => 'local',
                'uzenet'   => 'Jelenleg nincs elérhető étel az étlapon.',
                'ajanlott' => []
            ];
        }

        if ($this->geminiApiKey !== '' && function_exists('curl_init')) {
            $aiValasz = $this->kerdezzGeminiAit($etelek, $igeny, $kizartAllergenek, $maxAr);
            if ($aiValasz !== null) {
                return $aiValasz;
            }
        }

        return $this->helyiSzabalyAlapuAjanlo($etelek, $igeny, $kizartAllergenek, $maxAr);
    }

    private function kerdezzGeminiAit(array $etelek, string $igeny, array $kizartAllergenek, ?int $maxAr): ?array {
        $etlapLista = [];
        foreach ($etelek as $etel) {
            $etlapLista[] = [
                'id'            => (int)$etel['id'],
                'nev'           => $etel['nev'],
                'kategoria'     => $etel['kategoria'],
                'ar'            => (int)$etel['ar'],
                'leiras'        => $etel['leiras'] ?? '',
                'dietas_cimkek' => $etel['dietas_cimkek'] ?? '',
                'allergenek'    => $etel['allergenek'] ?? 'nincs'
            ];
        }

        $feltetelek = "Vendég kérése: " . ($igeny !== '' ? $igeny : 'Általános ajánlás az étlapról');
        if (!empty($kizartAllergenek)) {
            $feltetelek .= "\nKerülendő allergének: " . implode(', ', $kizartAllergenek);
        }
        if ($maxAr !== null && $maxAr > 0) {
            $feltetelek .= "\nMaximális ár ételenként: {$maxAr} Ft";
        }
        // A prompt összeállítása a Gemini AI számára, amely tartalmazza a vendég igényét, a kerülendő allergéneket, a maximális árat és az étlapot JSON formátumban.
        $prompt = "Te egy magyar étterem kedves, barátságos, szakértő digitális pincére vagy. A napszaknak megfelelően köszöntsd a vendéget. "
                . "Ha a vendég azt kérdezi, mennyi kalóriát érdemes vagy szeretne fogyasztani, adj rövid, érthető tájékoztatást a napi/étkezésenkénti kalóriakeretről, majd ajánlj 1-3 ételt az étlapról. "
                . "Ha kalóriakorlátot ad meg (pl. '500 kalória alatt', 'max 600 kcal'), csak olyan ételeket válassz, amelyek reálisan beleférnek ebbe a keretbe. "
                . "Ha a vendég teljesen másról kérdez, ami nem kapcsolódik az étteremhez, az ételekhez, az italokhoz, az allergénekhez, az árakhoz vagy a kalóriákhoz, udvariasan jelezd, hogy erre nem tudsz válaszolni, és az ajanlott_ids legyen []. "
                . "Csak az alábbi étlapról választhatsz, és szigorúan zárd ki a kerülendő allergéneket vagy a maximum árat túllépő ételeket.\n\n"
                . "{$feltetelek}\n\n"
                . "Étlap JSON:\n" . json_encode($etlapLista, JSON_UNESCAPED_UNICODE) . "\n\n"
                . "Válaszolj KIZÁRÓLAG érvényes JSON formátumban az alábbi szerkezettel (markdown nélkül):\n"
                . '{"uzenet": "Barátságos magyar nyelvű válasz", "ajanlott_ids": [1, 2]}';

        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent?key=" . urlencode($this->geminiApiKey);

        $payload = json_encode([
            'contents' => [
                ['parts' => [['text' => $prompt]]]
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature'      => 0.4
            ]
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 12
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
        error_log("Gemini HTTP {$httpCode}: " . ($response ?: curl_error($ch)));
        return null;
    }

        $decoded = json_decode($response, true);
        $rawText = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $aiJson  = json_decode(trim($rawText), true);

        if (!is_array($aiJson) || empty($aiJson['uzenet'])) {
            return null;
        }

        $ajanlottIds = array_map('intval', $aiJson['ajanlott_ids'] ?? []);
        $ajanlottEtelek = array_values(array_filter($etelek, fn($e) => in_array((int)$e['id'], $ajanlottIds, true)));

        return [
            'forras'   => 'gemini-ai',
            'uzenet'   => $aiJson['uzenet'],
            'ajanlott' => $ajanlottEtelek
        ];
    }

    private function helyiSzabalyAlapuAjanlo(array $etelek, string $igeny, array $kizartAllergenek, ?int $maxAr): array {
        $keresoSzoveg = mb_strtolower(trim($igeny));
        $kizartLower  = array_map(fn($a) => mb_strtolower(trim($a)), $kizartAllergenek);

        $relevansKulcsszavak = [
            'étel', 'etel', 'étlap', 'etlap', 'ajánl', 'ajanl', 'enni', 'eszik', 'főétel', 'foetel',
            'előétel', 'eloetel', 'leves', 'desszert', 'ital', 'saláta', 'salata',
            'kalóri', 'kalori', 'kcal', 'diéta', 'dieta', 'könnyű', 'konnyu', 'fogyás', 'fogyas',
            'allergén', 'allergen', 'glutén', 'gluten', 'laktóz', 'laktoz', 'tej', 'tojás', 'tojas', 'dió', 'dio',
            'ár', 'ar', 'ft', 'forint', 'olcsó', 'olcso', 'szia', 'hello', 'sziasztok'
        ];

        $vanRelevansSzo = false;
        if ($keresoSzoveg !== '') {
            foreach ($relevansKulcsszavak as $kulcsszo) {
                if (str_contains($keresoSzoveg, $kulcsszo)) {
                    $vanRelevansSzo = true;
                    break;
                }
            }
        }

        if ($keresoSzoveg !== '' && !$vanRelevansSzo && empty($kizartAllergenek) && ($maxAr === null || $maxAr <= 0)) {
            return [
                'forras'   => 'local-guard',
                'uzenet'   => 'Erre a kérdésre sajnos nem tudok válaszolni. Csak az étlapunkkal, az ételekkel, az allergénekkel, az árakkal és a kalóriákkal kapcsolatban tudok segíteni.',
                'ajanlott' => []
            ];
        }

        $szurt = array_filter($etelek, function ($etel) use ($kizartLower, $maxAr) {
            if ($maxAr !== null && $maxAr > 0 && (int)$etel['ar'] > $maxAr) {
                return false;
            }
            if (!empty($kizartLower) && !empty($etel['allergenek'])) {
                $etelAllergenek = array_map(fn($x) => mb_strtolower(trim($x)), explode(',', $etel['allergenek']));
                foreach ($kizartLower as $tiltott) {
                    if ($tiltott !== '' && in_array($tiltott, $etelAllergenek, true)) {
                        return false;
                    }
                }
            }
            return true;
        });

        $kaloriaKerdes = str_contains($keresoSzoveg, 'kalóri')
            || str_contains($keresoSzoveg, 'kalori')
            || str_contains($keresoSzoveg, 'kcal');

        $alacsonyKaloria = str_contains($keresoSzoveg, 'kevés')
            || str_contains($keresoSzoveg, 'alacsony')
            || str_contains($keresoSzoveg, 'könnyű')
            || str_contains($keresoSzoveg, 'konnyu')
            || str_contains($keresoSzoveg, 'fogyás')
            || str_contains($keresoSzoveg, 'fogyas');

        $pontozott = [];
        foreach ($szurt as $etel) {
            $pont = 0;
            $kat = mb_strtolower($etel['kategoria'] ?? '');
            $szoveg = mb_strtolower(
                ($etel['nev'] ?? '') . ' ' .
                $kat . ' ' .
                ($etel['leiras'] ?? '') . ' ' .
                ($etel['dietas_cimkek'] ?? '')
            );

            $becsultKcal = match (true) {
                str_contains($kat, 'előétel') || str_contains($kat, 'eloetel') || str_contains($kat, 'leves') => 280,
                str_contains($kat, 'desszert') => 450,
                str_contains($kat, 'ital') => 120,
                default => 620,
            };

            $etel['becsult_kcal'] = $becsultKcal;

            if ($alacsonyKaloria) {
                $pont += max(0, 1000 - $becsultKcal) / 50;
            }

            if ($keresoSzoveg !== '') {
                $szavak = preg_split('/\s+/', $keresoSzoveg);
                foreach ($szavak as $szo) {
                    if (mb_strlen($szo) >= 3 && str_contains($szoveg, $szo)) {
                        $pont += 10;
                    }
                }
            }
            $pontozott[] = ['etel' => $etel, 'pont' => $pont];
        }

        usort($pontozott, fn($a, $b) => $b['pont'] <=> $a['pont']);
        $topEtelek = array_map(fn($item) => $item['etel'], array_slice($pontozott, 0, 3));

        if ($kaloriaKerdes) {
            $uzenet = 'Általános irányelvként egy átlagos felnőtt napi energiaszükséglete kb. 2000 kcal (nőknél gyakran ~1800–2000 kcal, férfiaknál ~2200–2500 kcal, életkortól és mozgástól függően). Egy étkezésre kb. 400–700 kcal szokott reális lenni. Az étlapunkról ezeket érdemes megnézned:';
        } elseif (empty($topEtelek)) {
            $uzenet = 'Sajnos a megadott szűrőknek megfelelő ételt nem találtunk az étlapon.';
        } else {
            $uzenet = 'Az igényeid alapján ezeket az ételeket ajánljuk az étlapunkról:';
        }

        return [
            'forras'   => 'local-smart',
            'uzenet'   => $uzenet,
            'ajanlott' => $topEtelek
        ];
    }
}