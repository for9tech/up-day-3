<?php
trait Timestampable {
    public $createdAt;
    public function initTimestamp() {
        $this->createdAt = date("d.m.Y H:i");
    }
}

interface Renderable {
    public function render();
}

class User {
    public $name;
    public function __construct($name) {
        $this->name = trim($name) !== "" ? trim($name) : "Гость";
    }
    public function getRole() { return "Автор"; }
    public function canDelete() { return false; }
}

class Admin extends User {
    public function getRole() { return "Администратор"; }
    public function canDelete() { return true; }
}

class Comment implements Renderable {
    use Timestampable;
    public $author;
    public $text;
    public function __construct($author, $text) {
        $this->author = $author;
        $this->text = $text;
        $this->initTimestamp();
    }
    public function render() {
        $a = htmlspecialchars($this->author);
        $t = nl2br(htmlspecialchars($this->text));
        return "<div class='comment'><b>$a</b> <small>({$this->createdAt})</small><br>$t</div>";
    }
}

class Post implements Renderable {
    use Timestampable;
    public $id;
    public $author;
    public $title;
    public $text;
    public $likes = 0;
    private $comments = [];

    public function __construct($id, $author, $title, $text) {
        $this->id = $id;
        $this->author = $author;
        $this->title = $title;
        $this->text = $text;
        $this->initTimestamp();
    }

    public function addComment(Comment $c) {
        $this->comments[] = $c;
    }

    public function getComments() {
        return $this->comments;
    }

    public function commentsCount() {
        return count($this->comments);
    }

    public function like() {
        $this->likes++;
    }

    public function getPreview() {
        if (mb_strlen($this->text) <= 120) return $this->text;
        return mb_substr($this->text, 0, 120) . "...";
    }

    public function render($full = false) {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $body = $full ? nl2br(htmlspecialchars($this->text)) : nl2br(htmlspecialchars($this->getPreview()));
        $html = "<div class='post'><h2><a href='?post={$this->id}'>$t</a></h2>";
        $html .= "<small>$a • {$this->createdAt} • комментариев: {$this->commentsCount()}</small>";
        $html .= "<p>$body</p>";
        if (!$full && mb_strlen($this->text) > 120) {
            $html .= "<p><a href='?post={$this->id}'><b>Читать далее →</b></a></p>";
        }
        $html .= "<p><a href='?like={$this->id}'>❤ {$this->likes}</a></p></div>";
        return $html;
    }
}

class Blog {
    private $posts = [];
    private $file = "blog.json";

    public function addPost(Post $p) {
        array_unshift($this->posts, $p);
    }

    public function all() { return $this->posts; }

    public function nextId() {
        $max = 0;
        foreach ($this->posts as $p) {
            if ($p->id > $max) $max = $p->id;
        }
        return $max + 1;
    }

    public function findPost($id) {
        foreach ($this->posts as $p) {
            if ($p->id === $id) return $p;
        }
        return null;
    }

    public function removePost($id) {
        $this->posts = array_values(array_filter(
            $this->posts, fn($p) => $p->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->posts as $p) {
            $comments = [];
            foreach ($p->getComments() as $c) {
                $comments[] = [
                    "author" => $c->author,
                    "text" => $c->text,
                    "createdAt" => $c->createdAt,
                ];
            }
            $data[] = [
                "id" => $p->id,
                "author" => $p->author,
                "title" => $p->title,
                "text" => $p->text,
                "likes" => $p->likes,
                "createdAt" => $p->createdAt,
                "comments" => $comments,
            ];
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
            $p = new Post($a["id"], $a["author"], $a["title"], $a["text"]);
            $p->createdAt = $a["createdAt"];
            $p->likes = $a["likes"] ?? 0;
            foreach ($a["comments"] ?? [] as $ca) {
                $c = new Comment($ca["author"], $ca["text"]);
                $c->createdAt = $ca["createdAt"];
                $p->addComment($c);
            }
            $this->posts[] = $p;
        }
    }
}

$blog = new Blog();
$blog->load();

$user = ($_GET["role"] ?? "") === "admin"
    ? new Admin($_GET["uname"] ?? "Админ")
    : new User($_GET["uname"] ?? "Автор");

if (isset($_POST["title"], $_POST["text"])) {
    if (trim($_POST["title"]) !== "" && trim($_POST["text"]) !== "") {
        $authorName = trim($_POST["author_name"] ?? "") !== "" ? trim($_POST["author_name"]) : $user->name;
        $blog->addPost(new Post($blog->nextId(), $authorName, trim($_POST["title"]), trim($_POST["text"])));
        $blog->save();
    }
    header("Location: index.php" . (isset($_GET["role"]) ? "?role=" . $_GET["role"] : ""));
    exit;
}

if (isset($_POST["comment_text"], $_POST["post_id"])) {
    $post = $blog->findPost((int)$_POST["post_id"]);
    if ($post && trim($_POST["comment_text"]) !== "") {
        $cAuthor = trim($_POST["comment_author"] ?? "") !== "" ? trim($_POST["comment_author"]) : $user->name;
        $post->addComment(new Comment($cAuthor, trim($_POST["comment_text"])));
        $blog->save();
    }
    header("Location: index.php" . (isset($_GET["post"]) ? "?post=" . $_GET["post"] : ""));
    exit;
}

if (isset($_GET["like"])) {
    $post = $blog->findPost((int)$_GET["like"]);
    if ($post) {
        $post->like();
        $blog->save();
    }
    header("Location: index.php" . (isset($_GET["post"]) ? "?post=" . $_GET["post"] : ""));
    exit;
}

if (isset($_GET["delete"]) && $user->canDelete()) {
    $blog->removePost((int)$_GET["delete"]);
    $blog->save();
    header("Location: index.php?role=admin");
    exit;
}

$currentPost = isset($_GET["post"]) ? $blog->findPost((int)$_GET["post"]) : null;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мини-блог</title>
    <style>
        body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
        .post { border: 1px solid #ddd; border-radius: 10px; padding: 12px 18px; margin: 12px 0; }
        .comment { background: #f6f0e7; border-radius: 8px; padding: 8px 12px; margin: 6px 0 6px 20px; }
        form { background: #fbeee0; padding: 12px; border-radius: 8px; margin: 10px 0; }
        textarea, input[type=text] { width: 95%; margin: 4px 0; }
        h2 a { color: #111; text-decoration: none; }
        h2 a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<h1>Мини-блог</h1>

<p>Вы вошли как: <b><?= htmlspecialchars($user->name) ?></b> (<?= $user->getRole() ?>)
    | <a href="?role=admin">войти как админ</a>
    | <a href="./">войти как автор</a></p>

<?php if (!$currentPost): ?>
    <form method="post">
        <b>Новый пост</b><br>
        <input type="text" name="author_name" placeholder="Ваше имя" value="<?= htmlspecialchars($user->name) ?>"><br>
        <input type="text" name="title" placeholder="Заголовок" required><br>
        <textarea name="text" rows="3" placeholder="Текст поста" required></textarea><br>
        <button>Опубликовать</button>
    </form>
<?php endif; ?>

<?php if ($currentPost): ?>
    <p><a href="./">← Назад ко всем постам</a></p>
    <?= $currentPost->render(true) ?>
    <?php foreach ($currentPost->getComments() as $c): ?>
        <?= $c->render() ?>
    <?php endforeach; ?>
    <form method="post">
        <input type="hidden" name="post_id" value="<?= $currentPost->id ?>">
        <input type="text" name="comment_author" placeholder="Ваше имя" value="<?= htmlspecialchars($user->name) ?>">
        <input type="text" name="comment_text" placeholder="Ваш комментарий..." required>
        <button>Отправить</button>
    </form>
    <?php if ($user->canDelete()): ?>
        <a href="?role=admin&delete=<?= $currentPost->id ?>">🗑 Удалить пост</a>
    <?php endif; ?>
<?php else: ?>
    <?php foreach ($blog->all() as $post): ?>
        <?= $post->render(false) ?>
        <?php if ($user->canDelete()): ?>
            <a href="?role=admin&delete=<?= $post->id ?>">🗑 Удалить</a>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php if (count($blog->all()) === 0): ?>
    <p>Постов пока нет.</p>
<?php endif; ?>
</body>
</html>