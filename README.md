# 🍽️ Éttermi Webalkalmazás és AI Menüajánló Rendszer (`Etterem-AFP`)

Modern, reszponzív kliens-szerver architektúrára épülő éttermi webalkalmazás és adminisztrációs felület. A rendszer a digitális étlapkezelés és a valós idejű kapacitás-ellenőrzéssel működő online asztalfoglalás mellett **mesterséges intelligencia alapú (LLM) diétás menüajánló asszisztenssel** segíti a vendégeket.

---

## 📋 Tartalomjegyzék

- [Főbb funkciók](#-főbb-funkciók)
- [Felhasználói szerepkörök](#-felhasználói-szerepkörök)
- [Technológiai stack](#-technológiai-stack)
- [Projekt- és könyvtárszerkezet](#-projekt--és-könyvtárszerkezet)
- [Adatbázis-séma (MySQL)](#-adatbázis-séma-mysql)
- [Belső API végpontok](#-belső-api-végpontok)
- [Telepítés és konfiguráció](#-telepítés-és-konfiguráció)
- [Biztonsági megoldások](#-biztonsági-megoldások)
- [Kapcsolódó dokumentációk](#-kapcsolódó-dokumentációk)

---

## ✨ Főbb funkciók

* **Interaktív digitális étlap (`FC-02`):** Kategóriákba rendezett kínálat fotókkal, részletes összetevőkkel, árakkal, diétás címkékkel (`vegan`, `gluten-free`, `lactose-free`) és allergén-ikonokkal. Oldalfrissítés nélküli (AJAX/Fetch) allergén-kizárás és étrendi szűrés.
* **AI-alapú diétás menüajánló (`FC-03`):** Interaktív asszisztens, amely a vendég ételallergiái, étrendi megszorításai és preferenciái alapján állít össze több fogásos menüsort **kizárólag az adatbázisban aktuálisan elérhető (`is_available = 1`) ételekből**, szöveges indoklással.
* **Online asztalfoglalás (`FC-04`):** Valós idejű férőhely-ellenőrzéssel működő foglalási modul, amely tranzakción belüli kapacitás-újraellenőrzéssel akadályozza meg a túlfoglalást. Bejelentkezett felhasználók adatai automatikusan előtöltődnek.
* **Felhasználói fiók és hírlevél (`FC-05`):** Opcionális regisztráció, korábbi foglalások és státuszok (`pending`, `confirmed`, `cancelled`) nyomon követése, valamint egykattintásos hírlevél-feliratkozás.
* **Védett adminisztrációs felület (`FC-06`):** Kizárólag adminisztrátori jogosultsággal (`role = 7`) elérhető vezérlőpult az étlap (CRUD, képfeltöltés, allergének, napi elérhetőség), a foglalások és a hírlevelek menedzseléséhez.

---

## 👥 Felhasználói szerepkörök

| Szerepkör | Rendszerbeli azonosítás | Elérhető jogosultságok |
| :--- | :--- | :--- |
| **Vendég (Látogató)** | Nincs aktív munkamenet (`user_id = NULL`) | Étlap böngészése, allergén- és diétaszűrés, AI menüajánló használata, asztalfoglalás leadása, regisztráció. |
| **Regisztrált felhasználó** | Bejelentkezett fiók (`role = 1`) | Minden vendég funkció + személyes profil (`/profile.php`), foglalási előzmények követése, automatikus adatkitöltés, hírlevél-kezelés. |
| **Adminisztrátor** | Bejelentkezett fiók (`role = 7`) | Teljes körű hozzáférés az `/admin/` felületekhez (étlap, kategóriák, allergének, foglalások jóváhagyása/lemondása, hírlevelek). |

---

## 🛠️ Technológiai stack

* **Frontend:** HTML5, CSS3, Bootstrap 5 (Mobile-First reszponzív kialakítás), Natív JavaScript (ES6+, Fetch API)
* **Backend:** PHP 8.x (PDO adatbázis-illesztő, cURL, Session-alapú RBAC)
* **Adatbázis:** MySQL 8.0 (`InnoDB` tárolómotor, `utf8mb4_hungarian_ci` karakterkódolás, 3NF normalizált séma)
* **AI Integráció:** Külső LLM REST API (pl. OpenAI API / Google Gemini API) szerveroldali PHP proxy-n keresztül

---

## 📂 Projekt- és könyvtárszerkezet

```text
Etterem-AFP/
├── index.html                                  # Főoldal (bemutatkozás, kiemelt fogások, AI segítő belépési pont)
├── admin.html                                  # Admin felület tulajdonosoknak az étlap módosítására, új ételek felvitelére
├── script.js                                   # A frontend működéséhez szükséges script file
├── style.css                                   # A frontend designhoz szükséges
├── script.js                                   # API működéséhez szükséges script
├── etteremAdatbazis.sql                        # Az adatbázis létrehozásához szükséges .sql dump
├── api/
│   ├── DataRepositroy.php                      # Az adatbázishoz való csatlakozás
│   ├── index.php                               # API végpontok
│   ├── storage.json                            # A php backend működéséhez szükséges file
│   └── .htaccess                               # A php backend működéséhez szükséges config file
├── documents/
│   ├── Rendszerterv.docx                       # A program rendszerterve .docx kiterjesztésben
│   ├── Rendszerterv.md                         # A program rendszerterve .md kiterjesztésben
│   ├── FunkcionálisSpecifikacio.docx           # A program funkcionális specifikációi .docx kiterjesztésben
│   └── FunkcionálisSpecifikacio.md             # A program funkcionális specifikációi .md kiterjesztésben
├── testing/
│   ├── EtteremBugriport.docx                   # A program bugriportjai .docx formátumban
│   └── EtteremTesztelésiJegyzokonyv.docx       # A program tesztelési jegyzőkönyve .docx formátumban
└── assets/
    ├── css/                                    # Egyedi stíluslapok
    └── js/                                     # Kliensoldali szkriptek (Fetch API, validáció)
```

---

## 🗄️ Adatbázis-séma (MySQL)

A `restaurant_db` adatbázis **6 relációs táblából** épül fel, szigorú idegen kulcsos (`FOREIGN KEY`) és tartományi (`CHECK`) kényszerekkel:

1. **`users`**: Felhasználók és adminisztrátorok adatai (`id`, `name`, `email`, `password_hash`, `password_salt`, `phone`, `role` [`1` = user, `7` = admin], `newsletter_subscribed`, `created_at`).
2. **`categories`**: Étlap kategóriák megjelenítési sorrenddel (`id`, `name`, `sort_order`).
3. **`dishes`**: Ételek és italok (`id`, `category_id`, `name`, `description`, `price`, `image_url`, `dietary_tags`, `is_available`).
4. **`allergens`**: Allergének törzsadatai (`id`, `name`, `code` – pl. `GLU`, `LAC`, `EGG`, `NUT`).
5. **`dish_allergens`**: Ételek és allergének több-a-többhöz ($N:M$) kapcsolótáblája (`dish_id`, `allergen_id`).
6. **`reservations`**: Asztalfoglalások (`id`, `user_id`, `guest_name`, `guest_email`, `guest_phone`, `reservation_date`, `reservation_time`, `guests_count`, `notes`, `status`).

---

## 🔌 Belső API végpontok

Minden kérés a központi `/api/index.php` REST routeren keresztül fut, és a `DataRepository` rétegen keresztül JSON formátumban kommunikál:

| Metódus és végpont | Bemenet | Kimenet | Leírás |
| :--- | :--- | :--- | :--- |
| `GET /api/etelek` | — | `{status, data: [...]}` | Lekéri az elérhető étlap tételeit (`getEtelek()`). |
| `POST /api/etelek` | `{food_name \| nev, ...}` | `{status, message, data}` | Validálja az étel nevét, majd rögzíti az új fogást az adatbázisban (`addEtel()`). |
| `GET /api/foglalasok` | — | `{status, data: [...]}` | Listázza a rögzített asztalfoglalásokat (`getFoglalasok()`). |
| `POST /api/foglalasok` | `{guest_name, email, date, time, ...}` | `{status, message, data}` | Ellenőrzi a kötelező mezőket, majd rögzíti a foglalást (`addFoglalas()`). |
| `PATCH /api/foglalasok/{id}` | `{allapot}` | `{status, message}` | Az URI-ból kinyert `{id}` alapján frissíti a foglalás státuszát (`updateFoglalasStatus()`, alapértelmezett: `'Visszaigazolva'`). |
| `GET /api/statisztikak` | — | `{status, data: {...}}` | Lekéri az éttermi rendszer összesített statisztikai mutatóit (`getStatisztikak()`). |
| `POST /api/login` | `{email, password, role?}` | `{status, message, user: {email, role}}` | Ellenőrzi a belépést (`verifyLogin()` / `password_verify`), admin kérésnél ellenőrzi az `'admin'` szerepkört, és megújítja a munkamenetet (`session_regenerate_id(true)`). |
| `POST /api/register` | `{email, password}` | `{status, message, user: {email, role}}` | Validálja az e-mail címet és a min. 8 karakteres jelszót, majd létrehozza a fiókot mindig `'guest'` szerepkörrel (`addUser()`). |
| `POST /api/ajanlo` | `{igeny \| prompt \| message, allergenek?, max_ar?}` | `{status, data}` | Feldolgozza a szöveges igényt, a tiltott allergéneket és a max. árat, majd visszaadja az AI menüajánlást (`getAiAjanlas()`). |

---

---

## 🚀 Telepítés és konfiguráció

1. **Repó klónozása:**
   ```bash
   git clone https://github.com/Oliver251251/Etterem-AFP.git
   cd Etterem-AFP
   ```

2. **Adatbázis importálása:**
   * Hozz létre egy `restaurant_db` nevű adatbázist MySQL 8.0 szerveren (`utf8mb4_hungarian_ci` kódolással).
   * Importáld az adatbázis-sémát és a tesztadatokat tartalmazó `.sql` fájlt (phpMyAdminon keresztül vagy parancssorból):
     ```bash
     mysql -u root -p < restaurant_db.sql
     ```

3. **Konfigurációs fájlok beállítása:**
   * Állítsd be a MySQL kapcsolati adatokat a `/config/db.php` fájlban (host, adatbázisnév, felhasználónév, jelszó).
   * Add meg a külső LLM szolgáltató API kulcsát a `/config/ai_config.php` fájlban.

4. **Webszerver elindítása:**
   * Helyezd a projektet egy PHP 8.x támogatással rendelkező webszerver (pl. XAMPP, Laragon, Apache/Nginx) gyökérkönyvtárába, majd nyisd meg böngészőben.

---

## 🔒 Biztonsági megoldások

* **Egyedi SHA-256 jelszótárolás:** Regisztrációkor minden felhasználóhoz egyedi hash generálódik, az ellenőrzés pedig időzítéses támadások ellen védett `hash_equals()` függvénnyel történik.
* **AI API kulcs védelme:** A kliensoldali JavaScript soha nem kommunikál közvetlenül a külső AI szolgáltatóval; az API kulcs kizárólag a szerveroldali PHP proxyban érhető el.
* **SQL Injection, XSS és CSRF védelem:** Paraméterezett PDO lekérdezések, `htmlspecialchars()` kimeneti szűrés és munkamenet-alapú szerepkör-ellenőrzés (`$_SESSION['role'] === 7`).

---

## 📄 Kapcsolódó dokumentációk

* **Funkcionális specifikáció:** `Ettermi_Webalkalmazas_Funkcionalis_Specifikacio_v2.docx` – Részletes funkciócsoportok (`FC-01`–`FC-06`), használati esetek (`UC-01`–`UC-05`) és átadási kritériumok (`AC-01`–`AC-08`).
* **Rendszerterv:** `Ettermi_Webalkalmazas_Rendszerterv_v2.docx` – Háromrétegű architektúra, ER-diagram, MySQL táblaspecifikáció, API szerződések és tesztelési terv.
