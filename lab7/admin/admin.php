<?php

$secure = false;

if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off'){
    $secure = true;
}

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => $secure
]);

session_start();

if (!isset($_SESSION['csrf_admin'])){
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
}

require_once 'cfg_admin.php';
require_once __DIR__ . '/../vendor/autoload.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST'){

    if (!isset($_POST['token']) || !is_string($_POST['token']) ||!isset($_SESSION['csrf_admin']) ||
        !is_string($_SESSION['csrf_admin']) || !hash_equals($_SESSION['csrf_admin'], $_POST['token'])
    ){
        http_response_code(403);
        exit('Nieprawidłowy token CSRF');
    }
}

function FormularzLogowania(){
    $wynik = '
    <h1>Panel administratora</h1>
    <form method="POST" action="admin.php" class="formularz">
        <input type="hidden" name="token" value="' . htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8') . '">
        <label for="login">Login:</label>
        <input type="text" id="login" name="login" required>
        <label for="haslo">Hasło:</label>
        <input type="password" id="haslo" name="haslo" required>
        <input type="submit" value="Zaloguj się">
    </form>';
    return $wynik;
}

function ListaPodstron($pdo_admin){
    if (!isset($_SESSION['admin_zalogowany']) || $_SESSION['admin_zalogowany'] !== true){
        http_response_code(403);
        exit('Brak dostępu');
    }
    $wynik = '';
    $sql = "SELECT * FROM page_list ORDER BY id ASC";
    $result = $pdo_admin->query($sql);
    $wynik .= '<h1>Lista podstron</h1>';
    $wynik .= '<p><a href="admin.php?akcja=dodaj">Nowa podstrona</a></p>';
    $wynik .= '<table border="1">';
    $wynik .= '<tr>';
    $wynik .= '<th>ID</th>';
    $wynik .= '<th>Alias</th>';
    $wynik .= '<th>Tytuł</th>';
    $wynik .= '<th>Status</th>';
    $wynik .= '<th>Akcje</th>';
    $wynik .= '</tr>';

    while ($row = $result->fetch(PDO::FETCH_ASSOC)){
        $wynik .= '<tr>';
        $wynik .= '<td>' . $row['id'] . '</td>';
        $wynik .= '<td>' . htmlspecialchars($row['alias'], ENT_QUOTES, 'UTF-8') . '</td>';
        $wynik .= '<td>' . htmlspecialchars($row['page_title'], ENT_QUOTES, 'UTF-8') . '</td>';

        if ($row['status'] == 1){
            $wynik .= '<td>Opublikowana</td>';
        }else{
            $wynik .= '<td>Szkic</td>';
        }

        $wynik .= '<td>';
        $wynik .= '<a href="admin.php?akcja=edytuj&id=' . (int)$row['id'] . '">Edytuj</a>';
        if ($row['alias'] != 'glowna'){
            $wynik .= ' | <a href="admin.php?akcja=usun&id=' . (int)$row['id'] . '">Usuń</a>';
        }
        $wynik .= '</td>';
        $wynik .= '</tr>';
    }

    $wynik .= '</table>';
    $wynik .= '<p><a href="../index.php">Wróć do sklepu</a></p>';
    return $wynik;
}

function EdytujPodstrone($pdo_admin){
    if (!isset($_SESSION['admin_zalogowany']) || $_SESSION['admin_zalogowany'] !== true){
        http_response_code(403);
        return '<p>Brak dostępu</p>';
    }

    $wynik = '';
    $komunikat = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['zapisz'])){

        if (!isset($_POST['id']) || !is_string($_POST['id'])){
            http_response_code(400);
            return '<p>Nieprawidłowe ID podstrony</p>';
        }
        $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
        if ($id === false || $id <= 0){
            http_response_code(400);
            return '<p>Nieprawidłowe ID podstrony</p>';
        }
        if (isset($_POST['page_title']) && isset($_POST['page_content'])){
            if (!is_string($_POST['page_title']) || !is_string($_POST['page_content'])){
                http_response_code(400);
                return '<p>Nieprawidłowe dane formularza</p>';
            }
            $tytul = trim($_POST['page_title']);
            $tresc = $_POST['page_content'];
            if (strlen($tresc) > 60000){
                http_response_code(400);
                return '<p>Treść jest za długa</p>';
            }
            if (mb_strlen($tytul, 'UTF-8') < 1 || mb_strlen($tytul, 'UTF-8') > 255){
                return '<p>Tytuł musi mieć od 1 do 255 znaków</p>';
            }
        }else{
            http_response_code(400);
            return '<p>Nieprawidłowe dane formularza</p>';
        }

        if (!isset($_POST['status'])){
            $status = 0;
        }else if (is_string($_POST['status']) && $_POST['status'] === '1'){
            $status = 1;
        }else{
            http_response_code(400);
            return '<p>Nieprawidłowy status</p>';
        }

        $sql = "SELECT alias FROM page_list WHERE id = :id";
        $result = $pdo_admin->prepare($sql);
        $result->execute([':id' => $id]);

        $strona = $result->fetch(PDO::FETCH_ASSOC);

        if (!$strona){
            http_response_code(404);
            return '<p>Nie znaleziono podstrony</p>';
        }
        if ($strona['alias'] === 'glowna' && $status === 0){
            http_response_code(409);
            return '<p>Nie można wyłączyć publikacji strony głównej</p>';
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', 'p,br,b,strong,i,em,u,h1,h2,h3,ul,ol,li,a[href|title|class|id],div[class|id],span[class|id],iframe[src|width|height|title|allow|allowfullscreen|frameborder]');
        $config->set('HTML.SafeIframe', true);
        $config->set('URI.SafeIframeRegexp','#^https://www\.youtube\.com/embed/[a-zA-Z0-9_-]+$#');
        $purifier = new HTMLPurifier($config);
        $tresc = $purifier->purify($tresc);

        if (trim($tresc) === '' || strlen($tresc) > 60000){
            http_response_code(400);
            return '<p>Nieprawidłowa długość lub zawartość treści</p>';
        }



        $sql = "UPDATE page_list SET page_title = :tytul, page_content = :tresc, status = :status WHERE id = :id";
        $result = $pdo_admin->prepare($sql);
        $result->execute([
            ':tytul' => $tytul,
            ':tresc' => $tresc,
            ':status' => $status,
            ':id' => $id
        ]);

        $_SESSION['komunikat'] = 'Zapisano zmiany';
        header('Location: admin.php', true, 303);
        exit;

    }else{
        if (!isset($_GET['id']) || !is_string($_GET['id'])){
            http_response_code(400);
            return '<p>Nieprawidłowe ID podstrony</p>';
        }
        $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);

        if ($id === false || $id <= 0){
            http_response_code(400);
            return '<p>Nieprawidłowe ID podstrony</p>';
        }
    }

    $sql = "SELECT * FROM page_list WHERE id = :id";
    $result = $pdo_admin->prepare($sql);
    $result->execute([':id' => $id]);
    $row = $result->fetch(PDO::FETCH_ASSOC);
    if (!$row){
        http_response_code(404);
        return '<p>Nie znaleziono podstrony</p>';
    }


    $wynik .= '<h1>Edytuj podstronę</h1>';
    $wynik .= $komunikat;
    $wynik .= '
    <form method="POST" action="admin.php?akcja=edytuj" class="formularz">
        <input type="hidden" name="id" value="' . $row['id'] . '">
        <input type="hidden" name="token" value="' . htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8') . '">
        <label for="alias">Alias:</label>
        <input type="text" id="alias" value="' . htmlspecialchars($row['alias'], ENT_QUOTES, 'UTF-8') . '" readonly>
        <label for="page_title">Tytuł:</label>
        <input type="text" id="page_title" name="page_title" value="' . htmlspecialchars($row['page_title'], ENT_QUOTES, 'UTF-8') . '" required>
        <label for="page_content">Treść HTML:</label>
        <textarea id="page_content" name="page_content" rows="10" cols="50">' . htmlspecialchars($row['page_content'], ENT_QUOTES, 'UTF-8') . '</textarea>
        <label>
            <input type="checkbox" name="status" value="1" ' . ($row['status'] == 1 ? 'checked' : '') . '>
            Opublikowana
        </label>
        <input type="submit" name="zapisz" value="Zapisz zmiany">
    </form>';
    $wynik .= '<p><a href="admin.php">Powrót do listy podstron</a></p>';
    return $wynik;
}


function DodajNowaPodstrone($pdo_admin){
    if (!isset($_SESSION['admin_zalogowany']) || $_SESSION['admin_zalogowany'] !== true){
        http_response_code(403);
        exit('Brak dostępu');
    }
    $alias = '';
    $tytul = '';
    $tresc = '';
    $status = 0;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dodaj'])){
        if (
            !isset($_POST['alias']) ||
            !isset($_POST['page_title']) ||
            !isset($_POST['page_content']) ||
            !is_string($_POST['alias']) ||
            !is_string($_POST['page_title']) ||
            !is_string($_POST['page_content'])
        ){
            http_response_code(400);
            return '<p>Nieprawidłowe dane formularza</p>';
        }
        $alias = trim($_POST['alias']);
        $tytul = trim($_POST['page_title']);
        $tresc = $_POST['page_content'];

        if (!preg_match('/^[a-z0-9-]{1,20}$/', $alias)){
            return '<p>Alias musi mieć od 1 do 20 znaków: małe litery, cyfry lub myślniki</p>';
        }

        if ($alias === 'glowna'){
            http_response_code(409);
            return '<p>Alias glowna jest zarezerwowany</p>';
        }

        if (mb_strlen($tytul, 'UTF-8') < 1 || mb_strlen($tytul, 'UTF-8') > 255){
            return '<p>Tytuł musi mieć od 1 do 255 znaków</p>';
        }
        if (strlen($tresc) > 60000){
            http_response_code(400);
            return '<p>Treść jest za długa</p>';
        }
        if (!isset($_POST['status'])){
            $status = 0;
        }else if (is_string($_POST['status']) && $_POST['status'] === '1'){
            $status = 1;
        }else{
            http_response_code(400);
            return '<p>Nieprawidłowy status</p>';
        }
        $sql = "SELECT id FROM page_list WHERE alias = :alias";
        $result = $pdo_admin->prepare($sql);
        $result->execute([':alias' => $alias]);
        if ($result->fetch(PDO::FETCH_ASSOC)){
            http_response_code(409);
            return '<p>Taki alias już istnieje</p>';
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set(
            'HTML.Allowed',
            'p,br,b,strong,i,em,u,h1,h2,h3,ul,ol,li,a[href|title|class|id],div[class|id],span[class|id],iframe[src|width|height|title|allow|allowfullscreen|frameborder]'
        );
        $config->set('HTML.SafeIframe', true);
        $config->set('URI.SafeIframeRegexp','#^https://www\.youtube\.com/embed/[a-zA-Z0-9_-]+$#');
        $purifier = new HTMLPurifier($config);
        $tresc = $purifier->purify($tresc);
        if (trim($tresc) === '' || strlen($tresc) > 60000){
            return '<p>Nieprawidłowa długość lub zawartość treści</p>';
        }
        $sql = "INSERT INTO page_list (alias, page_title, page_content, status)
                VALUES (:alias, :tytul, :tresc, :status)";

        $result = $pdo_admin->prepare($sql);
        $result->execute([
            ':alias' => $alias,
            ':tytul' => $tytul,
            ':tresc' => $tresc,
            ':status' => $status
        ]);

        $_SESSION['komunikat'] = 'Dodano nową podstronę';
        header('Location: admin.php', true, 303);
        exit;
    }

    $wynik = '<h1>Nowa podstrona</h1>';

    $wynik .= '
    <form method="POST" action="admin.php?akcja=dodaj" class="formularz">
        <input type="hidden" name="token" value="' . htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8') . '">
        <label for="alias">Alias:</label>
        <input type="text" id="alias" name="alias" maxlength="20" required>
        <label for="page_title">Tytuł:</label>
        <input type="text" id="page_title" name="page_title" maxlength="255" required>
        <label for="page_content">Treść HTML:</label>
        <textarea id="page_content" name="page_content" rows="10" cols="50" required></textarea>
        <label>
            <input type="checkbox" name="status" value="1">Opublikowana</label>
        <input type="submit" name="dodaj" value="Dodaj podstronę">
    </form>';
    $wynik .= '<p><a href="admin.php">Powrót do listy podstron</a></p>';
    return $wynik;
}



function UsunPodstrone($pdo_admin){
    if (!isset($_SESSION['admin_zalogowany']) || $_SESSION['admin_zalogowany'] !== true){
        http_response_code(403);
        exit('Brak dostępu');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['usun'])){
        if (!isset($_POST['id']) || !is_string($_POST['id'])){
            http_response_code(400);
            return '<p>Nieprawidłowe ID podstrony</p>';
        }
        $id = filter_var($_POST['id'], FILTER_VALIDATE_INT);
    }else{
        if (!isset($_GET['id']) || !is_string($_GET['id'])){
            http_response_code(400);
            return '<p>Nieprawidłowe ID podstrony</p>';
        }
        $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);
    }
    if ($id === false || $id <= 0){
        http_response_code(400);
        return '<p>Nieprawidłowe ID podstrony</p>';
    }
    $sql = "SELECT id, alias, page_title FROM page_list WHERE id = :id";
    $result = $pdo_admin->prepare($sql);
    $result->execute([':id' => $id]);
    $row = $result->fetch(PDO::FETCH_ASSOC);
    if (!$row){
        http_response_code(404);
        return '<p>Nie znaleziono podstrony</p>';
    }
    if ($row['alias'] === 'glowna'){
        http_response_code(409);
        return '<p>Nie można usunąć strony głównej</p>';
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['usun'])){
        $sql = "DELETE FROM page_list WHERE id = :id";
        $result = $pdo_admin->prepare($sql);
        $result->execute([':id' => $id]);
        header('Location: admin.php', true, 303);
        exit;
    }
    $wynik = '<h1>Usuń podstronę</h1>';
    $wynik .= '<p>Czy na pewno chcesz usunąć tę podstronę?</p>';
    $wynik .= '<p>ID: ' . (int)$row['id'] . '</p>';
    $wynik .= '<p>Tytuł: ' . htmlspecialchars($row['page_title'], ENT_QUOTES, 'UTF-8') . '</p>';
    $wynik .= '
    <form method="POST" action="admin.php?akcja=usun" class="formularz">
        <input type="hidden" name="id" value="' . (int)$row['id'] . '">
        <input type="hidden" name="token" value="' . htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8') . '">
        <button type="submit" name="usun" value="1">Potwierdź usunięcie</button>
    </form>';
    $wynik .= '<p><a href="admin.php">Anuluj i wróć do listy</a></p>';
    return $wynik;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['wyloguj'])){
    if (!isset($_SESSION['admin_zalogowany']) || $_SESSION['admin_zalogowany'] !== true){
        http_response_code(403);
        exit('Brak dostępu');
    }
    unset($_SESSION['admin_zalogowany']);
    unset($_SESSION['csrf_admin']);
    session_regenerate_id(true);
    $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
    header('Location: admin.php', true, 303);
    exit;
}

$komunikat = '';
if (isset($_SESSION['komunikat'])) {
    $komunikat = $_SESSION['komunikat'];
    unset($_SESSION['komunikat']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])){
    if (!isset($_POST['login'], $_POST['haslo']) || !is_string($_POST['login']) || !is_string($_POST['haslo'])
    ){
        $komunikat = 'Nieprawidłowy login lub hasło';
    }else{
        $login = $_POST['login'];
        $haslo = $_POST['haslo'];
        if ($login === $admin_login && password_verify($haslo, $admin_skrot_hasla)){
            session_regenerate_id(true);
            $_SESSION['admin_zalogowany'] = true;
            $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
            header('Location: admin.php', true, 303);
            exit;
        }else{
            $komunikat = 'Nieprawidłowy login lub hasło';
        }
    }
}


echo '<!DOCTYPE html>';
echo '<html lang="pl">';
echo '<head>';
echo '<meta charset="UTF-8">';
echo '<title>Panel administratora</title>';
echo '<link rel="stylesheet" href="../css/style.css">';
echo '</head>';
echo '<body>';

if (isset($_SESSION['admin_zalogowany']) && $_SESSION['admin_zalogowany'] === true){
    $dozwolone_akcje = ['lista', 'dodaj', 'edytuj', 'usun'];

    if (isset($_GET['akcja']) && in_array($_GET['akcja'], $dozwolone_akcje, true)){
        $akcja = $_GET['akcja'];
    }else{
        $akcja = 'lista';
    }

    if ($akcja == 'lista'){
        echo ListaPodstron($pdo_admin);
    }else if ($akcja == 'edytuj'){
        echo EdytujPodstrone($pdo_admin);
    }else if ($akcja == 'dodaj'){
        echo DodajNowaPodstrone($pdo_admin);
    }else if ($akcja == 'usun'){
        echo UsunPodstrone($pdo_admin);
    }

    echo '
    <form method="POST" action="admin.php" class="formularz">
        <input type="hidden" name="token" value="' . htmlspecialchars($_SESSION['csrf_admin'], ENT_QUOTES, 'UTF-8') . '">
        <button type="submit" name="wyloguj">Wyloguj</button>
    </form>';

}else{
    echo '<p>' . htmlspecialchars($komunikat, ENT_QUOTES, 'UTF-8') . '</p>';
    echo FormularzLogowania();
}

echo '</body>';
echo '</html>';

?>
