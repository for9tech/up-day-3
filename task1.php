<?php
interface Renderable {
    public function render();
}

abstract class MediaItem implements Renderable {
    public $title;
    public $year;
    public $isBorrowed = false;

    public function __construct($title, $year) {
        $this->title = $title;
        $this->year = (int)$year;
    }

    abstract public function getType();

    public function matches($query) {
        return $query === "" || mb_stripos($this->title, $query) !== false;
    }

    public function getAge() {
        return (int)date("Y") - $this->year;
    }

    public function toggleBorrow() {
        $this->isBorrowed = !$this->isBorrowed;
    }
}

class Book extends MediaItem {
    public $author;

    public function __construct($title, $year, $author) {
        parent::__construct($title, $year);
        $this->author = $author;
    }

    public function getType() { return "Книга"; }

    public function matches($query) {
        return parent::matches($query) || mb_stripos($this->author, $query) !== false;
    }

    public function render() {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $bg = $this->isBorrowed ? "background:#f3f4f6;" : "";
        $mark = $this->isBorrowed ? " <b style='color:#b91c1c'>[на руках]</b>" : "";
        return "<div class='card-item' style='$bg'><b>$t</b><br>"
            . "{$this->getType()} • $a • {$this->year} г.<br>"
            . "<small>Возраст издания: {$this->getAge()} лет</small>$mark</div>";
    }
}

class Magazine extends MediaItem {
    public $number;

    public function __construct($title, $year, $number) {
        parent::__construct($title, $year);
        $this->number = (int)$number;
    }

    public function getType() { return "Журнал"; }

    public function render() {
        $t = htmlspecialchars($this->title);
        $bg = $this->isBorrowed ? "background:#f3f4f6;" : "";
        $mark = $this->isBorrowed ? " <b style='color:#b91c1c'>[на руках]</b>" : "";
        return "<div class='card-item' style='$bg'><b>$t</b><br>"
            . "{$this->getType()} • №{$this->number} • {$this->year} г.$mark</div>";
    }
}

class Dvd extends MediaItem {
    public $duration;

    public function __construct($title, $year, $duration) {
        parent::__construct($title, $year);
        $this->duration = (int)$duration;
    }

    public function getType() { return "DVD"; }

    public function render() {
        $t = htmlspecialchars($this->title);
        $bg = $this->isBorrowed ? "background:#f3f4f6;" : "";
        $mark = $this->isBorrowed ? " <b style='color:#b91c1c'>[на руках]</b>" : "";
        return "<div class='card-item' style='$bg'><b>$t</b><br>"
            . "🎬 {$this->getType()} • {$this->duration} мин • {$this->year} г.$mark</div>";
    }
}

class Library {
    private $items = [];
    private $file = "library.json";

    public function add(MediaItem $item) {
        $this->items[] = $item;
    }

    public function search($query) {
        $result = [];
        foreach ($this->items as $item) {
            if ($item->matches(trim($query))) $result[] = $item;
        }
        return $result;
    }

    public function count() {
        return count($this->items);
    }

    public function stats() {
        $s = ["book" => 0, "magazine" => 0, "dvd" => 0];
        foreach ($this->items as $item) {
            if ($item instanceof Book) $s["book"]++;
            elseif ($item instanceof Magazine) $s["magazine"]++;
            elseif ($item instanceof Dvd) $s["dvd"]++;
        }
        return $s;
    }

    public function sortByYear() {
        usort($this->items, fn($a, $b) => $a->year <=> $b->year);
    }

    public function save() {
        $data = [];
        foreach ($this->items as $item) {
            $data[] = $this->itemToArray($item);
        }
        file_put_contents(
            $this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            if ($a["type"] === "book") {
                $item = new Book($a["title"], $a["year"], $a["author"] ?? "");
            } elseif ($a["type"] === "magazine") {
                $item = new Magazine($a["title"], $a["year"], $a["number"] ?? 0);
            } elseif ($a["type"] === "dvd") {
                $item = new Dvd($a["title"], $a["year"], $a["duration"] ?? 0);
            } else {
                continue;
            }
            $item->isBorrowed = $a["isBorrowed"] ?? false;
            $this->items[] = $item;
        }
    }

    private function itemToArray(MediaItem $item) {
        $base = [
            "title" => $item->title,
            "year" => $item->year,
            "isBorrowed" => $item->isBorrowed,
        ];
        if ($item instanceof Book) {
            return array_merge($base, ["type" => "book", "author" => $item->author]);
        }
        if ($item instanceof Magazine) {
            return array_merge($base, ["type" => "magazine", "number" => $item->number]);
        }
        return array_merge($base, ["type" => "dvd", "duration" => $item->duration]);
    }

    public function getByIndex($i) {
        return $this->items[$i] ?? null;
    }
}

$lib = new Library();
$lib->load();

if (isset($_POST["title"], $_POST["year"], $_POST["kind"])) {
    $title = trim($_POST["title"]);
    $year = (int)$_POST["year"];
    if ($title !== "" && $year > 1400 && $year <= (int)date("Y")) {
        if ($_POST["kind"] === "book") {
            $lib->add(new Book($title, $year, trim($_POST["author"] ?? "")));
        } elseif ($_POST["kind"] === "magazine") {
            $lib->add(new Magazine($title, $year, (int)($_POST["number"] ?? 0)));
        } elseif ($_POST["kind"] === "dvd") {
            $lib->add(new Dvd($title, $year, (int)($_POST["duration"] ?? 0)));
        }
        $lib->save();
        header("Location: index.php");
        exit;
    }
}

if (isset($_GET["borrow"])) {
    $item = $lib->getByIndex((int)$_GET["borrow"]);
    if ($item) {
        $item->toggleBorrow();
        $lib->save();
    }
    header("Location: index.php" . (isset($_GET["q"]) ? "?q=" . urlencode($_GET["q"]) : ""));
    exit;
}

if (isset($_GET["sort"]) && $_GET["sort"] === "year") {
    $lib->sortByYear();
    $lib->save();
}

$query = $_GET["q"] ?? "";
$found = $lib->search($query);
$stats = $lib->stats();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Библиотека</title>
    <style>
        body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
        .card-item { border: 1px solid #ccc; border-radius: 8px; padding: 10px 14px; margin: 8px 0; }
        form { margin: 14px 0; padding: 12px; background: #eef2fb; border-radius: 8px; }
        .stats { background: #f3f4f6; padding: 10px; border-radius: 6px; margin: 10px 0; }
        a { color: #047857; text-decoration: none; margin-left: 8px; }
    </style>
</head>
<body>
<h1>Электронная библиотека</h1>

<div class="stats">
    Всего: <b><?= $lib->count() ?></b> |
    Книг: <b><?= $stats["book"] ?></b>,
    Журналов: <b><?= $stats["magazine"] ?></b>,
    DVD: <b><?= $stats["dvd"] ?></b> |
    <a href="?sort=year<?= $query !== "" ? "&q=" . urlencode($query) : "" ?>">Сортировать по году ↑</a>
</div>

<form method="get">
    <input type="text" name="q" placeholder="Поиск по названию или автору..."
           value="<?= htmlspecialchars($query) ?>">
    <button>Найти</button>
</form>

<form method="post">
    <b>Добавить издание:</b><br>
    <select name="kind">
        <option value="book">Книга</option>
        <option value="magazine">Журнал</option>
        <option value="dvd">DVD</option>
    </select>
    <input type="text" name="title" placeholder="Название" required>
    <input type="number" name="year" placeholder="Год" required>
    <input type="text" name="author" placeholder="Автор (для книги)">
    <input type="number" name="number" placeholder="Номер (для журнала)">
    <input type="number" name="duration" placeholder="Длительность, мин (для DVD)">
    <button>Добавить</button>
</form>

<p>Найдено изданий: <b><?= count($found) ?></b></p>

<?php foreach ($found as $i => $item): ?>
    <?php
    $realIndex = array_search($item, $lib->search($query));
    // ищем реальный индекс в полном массиве библиотеки
    $allItems = [];
    $reflection = new ReflectionClass($lib);
    $prop = $reflection->getProperty("items");
    $prop->setAccessible(true);
    $allItems = $prop->getValue($lib);
    $idx = array_search($item, $allItems);
    ?>
    <?= $item->render() ?>
    <a href="?borrow=<?= $idx ?><?= $query !== "" ? "&q=" . urlencode($query) : "" ?>">
        <?= $item->isBorrowed ? "Вернуть" : "Выдать" ?>
    </a>
<?php endforeach; ?>

<?php if (count($found) === 0): ?>
    <p>Ничего не найдено.</p>
<?php endif; ?>
</body>
</html>