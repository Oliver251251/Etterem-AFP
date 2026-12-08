# ÉTTERMI WEBALKALMAZÁS – Rendszerterv

**Technológiai architektúra, adatbázis-séma, API végpontok és biztonsági megvalósítás**

> `HTML5 & BOOTSTRAP 5` • `JAVASCRIPT` • `PHP 8.X` • `MYSQL 8.0` • `LLM AI API`

| Dokumentum attribútum | Részletek |
| :--- | :--- |
| **Projekt** | Éttermi Webalkalmazás és AI Menüajánló Rendszer |
| **Dokumentumverzió** | 2.0 (Teljes átírás a megadott séma alapján) |
| **Készítés dátuma** | 2026. november 23. |
| **Felhasználás** | AFP Éttermi webalkalmazás dokumentációja |

**A dokumentum célja:** Az éttermi webalkalmazás működésének, felépítésének és technológiai megvalósításának részletes műszaki leírása. A dokumentáció rögzíti a háromrétegű architektúrát, a frissített MySQL relációs adatbázis-sémát, a belső API végpontokat, az AI-alapú menüajánló működési folyamatát, valamint a biztonsági és tesztelési követelményeket.

---

## 1. Projektcél és tervezési alapelvek

Az éttermi webalkalmazás egy modern, reszponzív kliens-szerver rendszer, amely digitális étlapot, online asztalfoglalást, AI-alapú diétás menüajánlót és védett adminisztrációs felületet egyesít.

### 1.1 Célkitűzés

A rendszer kettős célt szolgál: egyrészt magas színvonalú digitális élményt nyújt az étterem vendégei számára (interaktív étlap, allergén-szűrés, online asztalfoglalás, mesterséges intelligencia alapú személyre szabott menüajánlás, valamint opcionális regisztrációhoz kötött hírlevél- és kedvezménykezelés), másrészt hatékony, könnyen kezelhető adminisztrációs felületet biztosít az étterem személyzete számára a kínálat, a foglalások és a hírlevelek naprakészen tartásához.

### 1.2 Tervezési alapelvek

* A vendégek regisztráció nélkül is teljes körűen böngészhetik az étlapot, használhatják az AI menüajánlót és foglalhatnak asztalt.
* A kliensoldali JavaScript közvetlenül SOHA nem kommunikál a külső AI szolgáltatóval, így az API kulcs nem kerül ki a böngészőbe; minden kérés a PHP backend proxy végpontján keresztül fut.
* Az adatok normalizált (3NF) MySQL relációs adatbázisban tárolódnak, szigorú idegen kulcsos hivatkozási épség (Foreign Key) mellett.
* A jelszavak védelmét felhasználónként egyedi, regisztrációkor a jelszóból képzett SHA-256 hash biztosítja.
* A felület Bootstrap 5 alapokon reszponzív (Mobile-First), és aszinkron (Fetch API) hívásokkal biztosít gyors felhasználói visszajelzést.

### 1.3 Hatókör

| Hatókörben | Hatókörön kívül |
| :--- | :--- |
| Digitális étlap, részletes ételadatlap és allergén-szűrés | Online ételrendelés és házhozszállítási fizetési kapu |
| Kapacitásalapú online asztalfoglalás vendégeknek és tagoknak | Kuponkezelő modul (`coupons` tábla a jelenlegi verzióból törölve) |
| AI-alapú diétás menüajánló segítő (LLM integráció) | Valós idejű asztaltérkép / POS kasszarendszer szinkronizáció |
| Felhasználói regisztráció, profil, hírlevél és RBAC admin felület | [Kiegészítendő: további, hatókörön kívül eső funkciók, ha vannak] |

---

## 2. Felhasználók és rendszerkörnyezet

A rendszer három elkülönített felhasználói kört kezel eltérő jogosultsági szintekkel, klasszikus webes kliens-szerver futási környezetben.

### 2.1 Szerepkörök

| Szerepkör | Cél | Hozzáférés |
| :--- | :--- | :--- |
| **Vendég (Nem regisztrált)** | Étlap böngészése, asztalfoglalás és AI menüajánló használata | Regisztráció nélküli publikus felületek (étlap, szűrők, foglalás, AI segítő) |
| **Regisztrált felhasználó (`role = 1`)** | Személyes profil, gyorsabb foglalás és hírlevél-feliratkozás | Minden vendég funkció + hírlevél-beállítások |
| **Adminisztrátor (`role = 7`)** | Éttermi kínálat, foglalások és hírlevelek teljes körű kezelése | Védett `/admin` felület (CRUD jogosultság étlap, kategóriák, allergének, foglalások felett) |

### 2.2 Futási környezet

* **Kliens:** Modern Chromium, Firefox vagy Safari böngésző JavaScript és Fetch API támogatással.
* **Frontend:** HTML5 szemantikus struktúra, CSS3 és Bootstrap 5 reszponzív keretrendszer.
* **Backend:** PHP 8.x szerveroldali futtatókörnyezet PDO adatbázis-illesztővel és cURL kiterjesztéssel.
* **Adatbázis:** MySQL 8.0 relációs adatbázis-kezelő InnoDB tárolómotorral és `utf8mb4_hungarian_ci` karakterkódolással.
* **Külső AI szolgáltatás:** REST API alapú kapcsolat külső nagy nyelvi modellel (pl. OpenAI API / Google Gemini API).

### 2.3 Minőségi célok

| Terület | Mérhető cél |
| :--- | :--- |
| **Használhatóság** | A vendégek regisztráció nélkül, intuitív allergénszűrőkkel és azonnali kapacitás-visszajelzéssel használhatják az oldalt. |
| **Reszponzivitás** | Mobil (`360 px`), tablet (`768 px`) és asztali (`1920 px`) nézetben egyaránt törésmentes elrendezés Bootstrap 5 segítségével. |
| **Megbízhatóság** | Tranzakcionális MySQL tárolás és szerveroldali kapacitás-újraellenőrzés a túlfoglalás megakadályozására. |
| **Teljesítmény** | Aszinkron (AJAX/Fetch) adatlekérdezések és AI válaszadás betöltésjelző (spinner) mellett. |
| **Biztonság** | Felhasználónként egyedi SHA-256 jelszó-hashelés, PDO prepared statements és RBAC jogosultságkezelés. |

---

## 3. Rendszerarchitektúra és technológiai stack

A rendszer klasszikus háromrétegű (3-tier) kliens-szerver architektúrára épül, kiegészítve egy külső mesterséges intelligencia szolgáltatással.

### 3.1 Logikai architektúra

| Prezentációs réteg (Frontend) | Alkalmazási réteg (Backend) | Adatréteg és külső AI |
| :--- | :--- | :--- |
| HTML5 / CSS3 / Bootstrap 5<br>Natív JavaScript<br>Kliensoldali validáció<br>Aszinkron Fetch API hívások | PHP 8.x üzleti logika<br>Munkamenet (Session) és RBAC<br>SALT + HASH hitelesítés<br>Kapacitás-számítás és AI Proxy | MySQL 8.0 (InnoDB)<br>`restaurant_db` (6 tábla)<br>PDO Prepared Statements<br>Külső LLM AI REST API |

1. **Prezentációs réteg (Frontend):** HTML5 szemantikus struktúra, CSS3 és Bootstrap 5 a reszponzív elrendezéshez, valamint natív JavaScript a kliensoldali validációhoz, dinamikus szűréshez és aszinkron kommunikációhoz (Fetch API).
2. **Alkalmazás és üzleti logika réteg (Backend):** PHP 8.x alapú szerveroldali logika, amely kezeli a munkameneteket (Session), a hitelesítést, a numerikus szerepkör-alapú jogosultságokat (`1–7` skála), az asztalfoglalási kapacitás-számítást, valamint közvetítőként (proxyként) kommunikál a külső AI API felé.
3. **Adattárolási réteg (Adatbázis):** Relációs MySQL 8.0 adatbázis-kezelő (InnoDB tárolómotorral, `utf8mb4_hungarian_ci` karakterkódolással), amely biztosítja az adatok integritását és a tranzakciókezelést.
4. **Külső integráció (AI Szolgáltatás):** REST API alapú kapcsolat egy nagy nyelvi modellel (pl. OpenAI API / Google Gemini API), amely a szerveroldalról kapja meg az étlap aktuális JSON reprezentációját és a felhasználói megszorításokat.

### 3.2 Technológiai döntések

| Technológia | Feladat | Indoklás |
| :--- | :--- | :--- |
| **HTML5 & CSS3 (Bootstrap 5)** | Prezentációs felület | Szemantikus felépítés, gyors, konzisztens és mobilbarát rácsrendszer. |
| **JavaScript (Fetch)** | Kliensoldali interakció | Dinamikus allergénszűrés és aszinkron kommunikáció oldal-újratöltés nélkül. |
| **PHP 8.x (PDO)** | Szerveroldali üzleti logika | Egyszerű szerveroldali futtatás, biztonságos adatbázis-kezelés és API proxy szerepkör. |
| **MySQL 8.0 (InnoDB)** | Relációs adattárolás | ACID tranzakciók, idegen kulcsos hivatkozási épség és `CHECK` kényszerek támogatása. |
| **Külső LLM API** | AI diétás menüajánló | Természetes nyelvű igények értelmezése a MySQL-ből átadott aktuális étlap alapján. |

### 3.3 Projekt- és könyvtárszerkezet

| Útvonal / Fájl | Modul | Felelősségi kör |
| :--- | :--- | :--- |
| `/index.html` | Főoldal | Bemutatkozás, kiemelt fogások, étlap és az AI segítő belépési pontja. |
| `/admin.html` | Adminisztrációs felület | Felület tulajdonosoknak az étlap módosítására, új ételek felvitelére és foglalások kezelésére. |
| `/script.js` | Kliensoldali logika és API kommunikáció | A frontend működéséhez és a REST API végpontok eléréséhez szükséges szkriptek. |
| `/style.css` | Megjelenés és arculat | A frontend designhoz szükséges alap stíluslap. |
| `/etteremAdatbazis.sql` | Adatbázis-séma | A MySQL adatbázis és táblák létrehozásához szükséges `.sql` dump. |
| `/api/DataRepositroy.php` | Adatelérési réteg | Az adatbázishoz való csatlakozás és az üzleti/adatbázis műveletek megvalósítása. |
| `/api/index.php` | Központi REST API router | A belső API végpontok kéréseinek fogadása, útválasztása és JSON válaszok küldése. |
| `/api/storage.json` | Háttértároló / konfigurációs adatfájl | A PHP backend működéséhez szükséges adatfájl. |
| `/api/.htaccess` | Szerver konfiguráció | Az Apache URL-átirányítási és API útválasztási szabályai. |
| `/documents/` | Projekt dokumentáció | A Rendszerterv és a Funkcionális specifikáció `.docx` és `.md` formátumban. |
| `/testing/` | Tesztelési dokumentáció | A program bugriportjai (`EtteremBugriport.docx`) és tesztelési jegyzőkönyve (`EtteremTesztelésiJegyzokonyv.docx`). |
| `/assets/` (`css/`, `js/`) | Statikus erőforrások | Kiegészítő egyedi stíluslapok és kliensoldali szkriptek (Fetch API, validáció). |

### 3.4 Fizikai telepítés

1. A webkiszolgáló (pl. Apache / Nginx + PHP 8.x) dokumentumgyökerébe kerülnek az alkalmazás forrásfájljai.
2. A MySQL 8.0 szerveren lefut a `restaurant_db` adatbázist és a 6 táblát létrehozó SQL szkript (`utf8mb4_hungarian_ci` kódolással).
3. A `/config/db.php` és `/config/ai_config.php` fájlokban beállításra kerülnek az adatbázis-hozzáférési adatok és a külső LLM API kulcs.

---

## 4. Adatmodell és perzisztencia (MySQL)

A `restaurant_db` adatbázis normalizált (3NF) felépítésű, 6 darab InnoDB táblából áll, amelyek között idegen kulcsok (Foreign Key) biztosítják a hivatkozási épséget.

### 4.1 Táblák és mezők specifikációja

#### Tábla: `users` (Felhasználók és adminisztrátorok)

| Mező | Típus és kulcs | Szabály és jelentés |
| :--- | :--- | :--- |
| `id` | `INT UNSIGNED (PK, AI)` | Egyedi felhasználói azonosító. |
| `name` | `VARCHAR(100) NOT NULL` | Teljes név. |
| `email` | `VARCHAR(150) UNIQUE` | E-mail cím (egyedi bejelentkezési azonosító). |
| `password_hash` | `VARCHAR(255) NOT NULL` | A jelszóból és az egyedi SALT-ból képzett SHA-256 hash. |
| `password_salt` | `VARCHAR(64) NOT NULL` | Felhasználónként egyedi, regisztrációkor generált SALT (bejelentkezéskor az API lekéri). |
| `phone` | `VARCHAR(25) NULL` | Telefonszám (opcionális, foglaláshoz). |
| `role` | `TINYINT UNSIGNED NOT NULL` | Jogosultsági szint 1–7 között (`CHECK` constraint; `1` = normál felhasználó, `7` = adminisztrátor, alapértelmezett: `1`). |
| `newsletter_subscribed` | `TINYINT(1) NOT NULL` | Hírlevél feliratkozás állapota (`0` = nem, `1` = igen). |
| `created_at` | `TIMESTAMP` | Regisztráció időpontja (`CURRENT_TIMESTAMP`). |

#### Tábla: `categories` (Étlap kategóriák)

| Mező | Típus és kulcs | Szabály és jelentés |
| :--- | :--- | :--- |
| `id` | `INT UNSIGNED (PK, AI)` | Kategória azonosító. |
| `name` | `VARCHAR(80) NOT NULL` | Kategória neve (pl. Előételek, Levesek, Főételek). |
| `sort_order` | `INT NOT NULL` | Megjelenítési sorrend az étlapon (alapértelmezett: `0`). |

#### Tábla: `dishes` (Ételek és italok)

| Mező | Típus és kulcs | Szabály és jelentés |
| :--- | :--- | :--- |
| `id` | `INT UNSIGNED (PK, AI)` | Étel egyedi azonosítója. |
| `category_id` | `INT UNSIGNED (FK -> categories.id)` | Kapcsolódó kategória (`ON DELETE RESTRICT`, `ON UPDATE CASCADE`). |
| `name` | `VARCHAR(120) NOT NULL` | Étel/ital megnevezése. |
| `description` | `TEXT NULL` | Részletes leírás, összetevők. |
| `price` | `DECIMAL(10,2) NOT NULL` | Ár (Ft). |
| `image_url` | `VARCHAR(255) NULL` | Feltöltött kép elérési útvonala. |
| `dietary_tags` | `VARCHAR(150) NULL` | Diétás címkék vesszővel elválasztva (pl. `'vegan,gluten-free,lactose-free'`). |
| `is_available` | `TINYINT(1) NOT NULL` | Elérhető-e jelenleg az étlapon (`1` = igen, `0` = nem). |

#### Tábla: `allergens` (Allergének törzsadatai)

| Mező | Típus és kulcs | Szabály és jelentés |
| :--- | :--- | :--- |
| `id` | `INT UNSIGNED (PK, AI)` | Allergén azonosító. |
| `name` | `VARCHAR(80) NOT NULL` | Allergén megnevezése (pl. Glutén, Tej / Laktóz, Tojás, Diófélék). |
| `code` | `VARCHAR(10) UNIQUE` | Rövid kód / ikon azonosító (pl. `GLU`, `LAC`, `EGG`, `NUT`). |

#### Tábla: `dish_allergens` (Ételek és allergének N:M kapcsolótáblája)

| Mező | Típus és kulcs | Szabály és jelentés |
| :--- | :--- | :--- |
| `dish_id` | `INT UNSIGNED (Composite PK, FK)` | Hivatkozás a `dishes.id` mezőre (`ON DELETE CASCADE`). |
| `allergen_id` | `INT UNSIGNED (Composite PK, FK)` | Hivatkozás az `allergens.id` mezőre (`ON DELETE CASCADE`). |

#### Tábla: `reservations` (Asztalfoglalások)

| Mező | Típus és kulcs | Szabály és jelentés |
| :--- | :--- | :--- |
| `id` | `INT UNSIGNED (PK, AI)` | Foglalás azonosító. |
| `user_id` | `INT UNSIGNED (FK -> users.id, NULL)` | Regisztrált felhasználó ID; nem regisztrált vendégnél `NULL` (`ON DELETE SET NULL`). |
| `guest_name` | `VARCHAR(100) NOT NULL` | Foglaló neve. |
| `guest_email` | `VARCHAR(150) NOT NULL` | Foglaló e-mail címe. |
| `guest_phone` | `VARCHAR(25) NOT NULL` | Foglaló telefonszáma. |
| `reservation_date` | `DATE NOT NULL` | Foglalás napja. |
| `reservation_time` | `TIME NOT NULL` | Foglalás időpontja. |
| `guests_count` | `INT UNSIGNED NOT NULL` | Vendégek létszáma. |
| `notes` | `TEXT NULL` | Egyéb megjegyzés (pl. ablak melletti asztal, allergia). |
| `status` | `ENUM('pending', 'confirmed', 'cancelled')` | Foglalás státusza (alapértelmezett: `'pending'`). |

### 4.2 Adatbázis vizuális megjelenítése (ER-diagram)

```text
+------------------+       +--------------------+       +------------------+
|    categories    |       |       dishes       |       |    allergens     |
+------------------+       +--------------------+       +------------------+
| PK id            |---<   | PK id              |   >---| PK id            |
|    name          |       | FK category_id     |   |   |    name          |
|    sort_order    |       |    name            |   |   | UQ code          |
+------------------+       |    description     |   |   +------------------+
                           |    price           |   |
                           |    image_url       |   |   +------------------+
                           |    dietary_tags    |   |   |  dish_allergens  |
                           |    is_available    |   |   +------------------+
                           +--------------------+   +---| PK,FK dish_id    |
                                     |                  | PK,FK allergen_id|
                                     +----------------< +------------------+

+-------------------------+       +--------------------+
|          users          |       |    reservations    |
+-------------------------+       +--------------------+
| PK id                   |---<   | PK id              |
|    name                 |  0..N | FK user_id (NULL)  |
| UQ email                |       |    guest_name      |
|    password_hash        |       |    guest_email     |
|    password_salt        |       |    guest_phone     |
|    phone                |       |    reservation_date|
|    role (1..7)          |       |    reservation_time|
|    newsletter_subscribed|       |    guests_count    |
|    created_at           |       |    notes           |
+-------------------------+       |    status          |
                                  +--------------------+
```

*(Megjegyzés: Az eredeti DOCX dokumentumban beágyazott MySQL Workbench ER-diagram képe található ebben a szakaszban.)*

### 4.3 Relációs kapcsolatok és tárolási stratégia

| Kapcsolat / Szabály | Kényszer neve | Integritási működés |
| :--- | :--- | :--- |
| `categories (1) -> (N) dishes` | `fk_dishes_category` | Minden étel pontosan egy kategóriához tartozik. Kategória nem törölhető, amíg étel hivatkozik rá (`ON DELETE RESTRICT`). |
| `dishes (N) <-> (M) allergens` | `dish_allergens` (`fk_da_dish`, `fk_da_allergen`) | Egy étel több allergént is tartalmazhat, és egy allergén több ételben is előfordulhat. Étel vagy allergén törlésekor a kapcsolati rekordok automatikusan törlődnek (`ON DELETE CASCADE`). |
| `users (1) -> (0..N) reservations` | `fk_reservations_user` | A regisztrált felhasználók foglalásai a fiókjukhoz kötődnek; vendég foglalása esetén a `user_id` értéke `NULL`. Felhasználói fiók törlésekor a foglalási előzmény megmarad (`ON DELETE SET NULL`). |
| `users.role` tartomány-ellenőrzés | `chk_users_role_range` | Adatbázis szintű `CHECK` kényszer biztosítja, hogy a `role` mező értéke kizárólag `1` és `7` közötti egész szám lehessen (`1` = normál felhasználó, `7` = adminisztrátor). |
