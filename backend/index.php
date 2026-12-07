<?php
session_start();
require_once __DIR__ . '/DataRepository.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $repo = new DataRepository();
    $method = $_SERVER['REQUEST_METHOD'];

    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $scriptName = $_SERVER['SCRIPT_NAME'];

    if (str_starts_with($uri, $scriptName)) {
        $path = substr($uri, strlen($scriptName));
    } elseif (str_starts_with($uri, dirname($scriptName))) {
        $path = substr($uri, strlen(dirname($scriptName)));
    } else {
        $path = $uri;
    }

    $uriParts = array_values(array_filter(
        explode('/', trim($path, '/')),
        fn($p) => $p !== '' && $p !== 'index.php' && $p !== 'api'
    ));

    $resource = $uriParts[0] ?? '';
    $id = isset($uriParts[1]) ? (int)$uriParts[1] : null;

    $body = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    switch ($resource) {
        // 1. ÉTELEK VÉGPONT (GET /etelek, POST /etelek)
        case 'etelek':
            if ($method === 'GET') {
                echo json_encode(['status' => 'success', 'data' => $repo->getEtelek()]);
            } elseif ($method === 'POST') {
                $nev = trim($body['food_name'] ?? $body['nev'] ?? '');
                $ar  = $body['price'] ?? $body['ar'] ?? null;

                if ($nev === '') {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'Az étel neve kötelező!']);
                    exit;
                }

                if ($ar === null || !is_numeric($ar) || (float)$ar <= 0) {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'Az étel árának 0-nál nagyobb számnak kell lennie!']);
                    exit;
                }

                $created = $repo->addEtel($body);
                http_response_code(201);
                echo json_encode(['status' => 'success', 'message' => 'Új étel hozzáadva!', 'data' => $created]);
            } else {
                http_response_code(405);
                echo json_encode(['status' => 'error', 'message' => 'Nem támogatott HTTP metódus.']);
            }
            break;

        // 2. KATEGÓRIÁK VÉGPONT (GET /kategoriak)
        case 'kategoriak':
            if ($method === 'GET') {
                echo json_encode(['status' => 'success', 'data' => $repo->getKategoriak()]);
            } else {
                http_response_code(405);
            }
            break;

        // 3. FOGLALÁSOK VÉGPONT (GET /foglalasok?status=...&datum=..., POST /foglalasok, PATCH /foglalasok/{id})
        case 'foglalasok':
            if ($method === 'GET') {
                $statusFilter = $_GET['status'] ?? $_GET['allapot'] ?? null;
                $datumFilter  = $_GET['datum'] ?? $_GET['date'] ?? null;
                echo json_encode([
                    'status' => 'success',
                    'data'   => $repo->getFoglalasok($statusFilter, $datumFilter)
                ]);
            } elseif ($method === 'POST') {
                $guestName = trim($body['guest_name'] ?? $body['vendeg_nev'] ?? '');
                $email     = trim($body['email'] ?? $body['guest_email'] ?? '');
                $date      = trim($body['date'] ?? $body['datum'] ?? '');
                $time      = trim($body['time'] ?? $body['idopont'] ?? '');
                $guests    = (int)($body['guests'] ?? $body['vendegek_szama'] ?? 2);

                if ($guestName === '' || $email === '' || $date === '' || $time === '') {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'Minden kötelező mezőt tölts ki!']);
                    exit;
                }

                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'Érvénytelen e-mail cím formátum!']);
                    exit;
                }

                if ($guests < 1 || $guests > 20) {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'A vendégek száma 1 és 20 fő között lehet!']);
                    exit;
                }

                $created = $repo->addFoglalas($body);
                http_response_code(201);
                echo json_encode(['status' => 'success', 'message' => 'Foglalás sikeresen rögzítve!', 'data' => $created]);
            } elseif ($method === 'PATCH' && $id) {
                $allapot = $body['allapot'] ?? 'Visszaigazolva';
                $updated = $repo->updateFoglalasStatus($id, $allapot);
                if ($updated) {
                    echo json_encode(['status' => 'success', 'message' => 'Foglalás állapota frissítve!']);
                } else {
                    http_response_code(404);
                    echo json_encode(['status' => 'error', 'message' => 'A foglalás nem található.']);
                }
            } else {
                http_response_code(405);
                echo json_encode(['status' => 'error', 'message' => 'Nem támogatott metódus vagy hiányzó ID.']);
            }
            break;

        // 4. STATISZTIKÁK VÉGPONT (GET /statisztikak)
        case 'statisztikak':
            if ($method === 'GET') {
                echo json_encode(['status' => 'success', 'data' => $repo->getStatisztikak()]);
            } else {
                http_response_code(405);
            }
            break;

        // 5. BEJELENTKEZÉS VÉGPONT (POST /login)
        case 'login':
            if ($method === 'POST') {
                $email    = trim($body['email'] ?? '');
                $password = trim($body['password'] ?? '');
                $role     = $body['role'] ?? null;

                if ($email === '' || $password === '') {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'E-mail és jelszó megadása kötelező!']);
                    exit;
                }

                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'Érvénytelen e-mail cím formátum!']);
                    exit;
                }

                $user = $repo->authenticateUser($email, $password);

                if (!$user) {
                    http_response_code(401);
                    echo json_encode(['status' => 'error', 'message' => 'Hibás e-mail cím vagy jelszó!']);
                    exit;
                }

                if ($role !== null && $user['role'] !== $role) {
                    http_response_code(403);
                    echo json_encode(['status' => 'error', 'message' => 'Nincs jogosultságod ehhez a felülethez!']);
                    exit;
                }

                $_SESSION['user'] = $user;
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'Sikeres bejelentkezés!',
                    'user'    => $_SESSION['user']
                ]);
            } else {
                http_response_code(405);
            }
            break;

        // 6. REGISZTRÁCIÓ VÉGPONT (POST /register)
        case 'register':
            if ($method === 'POST') {
                $name     = trim($body['name'] ?? '');
                $email    = trim($body['email'] ?? '');
                $password = trim($body['password'] ?? '');
                $phone    = trim($body['phone'] ?? '') ?: null;

                if ($name === '' || $email === '' || $password === '') {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'Név, e-mail és jelszó megadása kötelező!']);
                    exit;
                }

                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'Érvénytelen e-mail cím formátum!']);
                    exit;
                }

                if (strlen($password) < 6) {
                    http_response_code(400);
                    echo json_encode(['status' => 'error', 'message' => 'A jelszónak legalább 6 karakter hosszúnak kell lennie!']);
                    exit;
                }

                try {
                    $newUser = $repo->registerUser($name, $email, $password, $phone);
                    $_SESSION['user'] = $newUser;
                    http_response_code(201);
                    echo json_encode([
                        'status'  => 'success',
                        'message' => 'Sikeres regisztráció!',
                        'user'    => $newUser
                    ]);
                } catch (RuntimeException $e) {
                    http_response_code(409);
                    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
                }
            } else {
                http_response_code(405);
            }
            break;

        // 7. AI ÉTELAJÁNLÓ VÉGPONT (POST /ajanlo)
        case 'ajanlo':
            if ($method === 'POST') {
                $igeny      = trim($body['igeny'] ?? $body['prompt'] ?? $body['message'] ?? '');
                $allergenek = is_array($body['allergenek'] ?? null) ? $body['allergenek'] : [];
                $maxAr      = isset($body['max_ar']) && is_numeric($body['max_ar']) ? (int)$body['max_ar'] : null;

                $ajanlas = $repo->getAiAjanlas($igeny, $allergenek, $maxAr);

                echo json_encode([
                    'status' => 'success',
                    'data'   => $ajanlas
                ]);
            } else {
                http_response_code(405);
                echo json_encode(['status' => 'error', 'message' => 'Használj POST kérést az ajánlóhoz!']);
            }
            break;

        default:
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Ismeretlen REST API végpont: ' . htmlspecialchars($resource)]);
            break;
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Adatbázis hiba: ' . $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Szerverhiba: ' . $e->getMessage()]);
}