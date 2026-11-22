
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit();
}

$pdo = new PDO(
    "mysql:host=localhost;dbname=tienda_merary;charset=utf8mb4",
    "root",
    "",
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$mensaje = "";
$editar = null;

// Cambiar estado
if (isset($_GET["estado"])) {
    $stmt = $pdo->prepare(
        "UPDATE categorias SET estado = IF(estado=1,0,1) WHERE id_categoria=?"
    );
    $stmt->execute([(int)$_GET["estado"]]);
    header("Location: categorias.php?mensaje=estado");
    exit();
}

// Guardar categoría
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = $_POST["id_categoria"] ?? "";
    $nombre = trim($_POST["nombre"]);
    $descripcion = trim($_POST["descripcion"]);

    if ($nombre === "") {
        $mensaje = "El nombre de la categoría es obligatorio.";
    } else {
        if ($id !== "") {
            $stmt = $pdo->prepare(
                "UPDATE categorias SET nombre=?, descripcion=? WHERE id_categoria=?"
            );
            $stmt->execute([$nombre, $descripcion, (int)$id]);
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO categorias (nombre, descripcion) VALUES (?,?)"
            );
            $stmt->execute([$nombre, $descripcion]);
        }

        header("Location: categorias.php?mensaje=guardado");
        exit();
    }
}

// Cargar categoría para editar
if (isset($_GET["editar"])) {
    $stmt = $pdo->prepare(
        "SELECT * FROM categorias WHERE id_categoria=?"
    );
    $stmt->execute([(int)$_GET["editar"]]);
    $editar = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Listado
$categorias = $pdo->query("
    SELECT * FROM categorias ORDER BY id_categoria DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET["mensaje"])) {
    $mensaje = $_GET["mensaje"] === "estado"
        ? "Estado actualizado correctamente."
        : "Categoría guardada correctamente.";
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Categorías | Tienda Merary</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<style>
body{background:#f4f6f9;font-family:Arial}
.header{background:#172033;color:white;padding:22px;border-radius:12px}
.card{border:0;border-radius:14px;box-shadow:0 3px 14px #00000012}
.btn-merary{background:#ff9f43;color:#172033;font-weight:bold}
.btn-merary:hover{background:#ed8c30;color:#172033}
</style>
</head>
<body>
<div class="container py-4">

<div class="header mb-4 d-flex justify-content-between align-items-center flex-wrap">
    <div>
        <h3><i class="bi bi-tags"></i> Gestión de categorías</h3>
        <p class="mb-0">Organización de productos - Tienda Merary</p>
    </div>
    <a href="dashboard.php" class="btn btn-light mt-2">
        <i class="bi bi-house"></i> Regresar al inicio
    </a>
</div>

<?php if ($mensaje): ?>
<div class="alert alert-info"><?= htmlspecialchars($mensaje) ?></div>
<?php endif; ?>

<div class="card p-4 mb-4">
<h5 class="mb-3"><?= $editar ? "Editar categoría" : "Registrar categoría" ?></h5>

<form method="POST">
<input type="hidden" name="id_categoria" value="<?= $editar["id_categoria"] ?? "" ?>">

<div class="mb-3">
<label class="form-label">Nombre de la categoría *</label>
<input type="text" name="nombre" class="form-control" required
value="<?= htmlspecialchars($editar["nombre"] ?? "") ?>"
placeholder="Ejemplo: Bebidas">
</div>

<div class="mb-3">
<label class="form-label">Descripción</label>
<textarea name="descripcion" class="form-control" rows="3"
placeholder="Descripción de la categoría"><?= htmlspecialchars($editar["descripcion"] ?? "") ?></textarea>
</div>

<button type="submit" class="btn btn-merary">
<i class="bi bi-save"></i> Guardar categoría
</button>

<?php if ($editar): ?>
<a href="categorias.php" class="btn btn-secondary">Cancelar</a>
<?php endif; ?>
</form>
</div>

<div class="card p-4">
<h5 class="mb-3">Categorías registradas</h5>
<div class="table-responsive">
<table class="table table-hover align-middle">
<thead class="table-dark">
<tr>
<th>ID</th>
<th>Nombre</th>
<th>Descripción</th>
<th>Estado</th>
<th>Acciones</th>
</tr>
</thead>
<tbody>
<?php foreach ($categorias as $c): ?>
<tr>
<td><?= $c["id_categoria"] ?></td>
<td><?= htmlspecialchars($c["nombre"]) ?></td>
<td><?= htmlspecialchars($c["descripcion"] ?? "") ?></td>
<td>
<span class="badge <?= $c["estado"] ? "bg-success" : "bg-secondary" ?>">
<?= $c["estado"] ? "Activa" : "Inactiva" ?>
</span>
</td>
<td class="text-nowrap">
<a href="categorias.php?editar=<?= $c["id_categoria"] ?>"
class="btn btn-warning btn-sm">
<i class="bi bi-pencil"></i> Editar
</a>

<a href="categorias.php?estado=<?= $c["id_categoria"] ?>"
class="btn btn-secondary btn-sm"
onclick="return confirm('¿Deseas cambiar el estado de esta categoría?')">
<i class="bi bi-arrow-repeat"></i>
<?= $c["estado"] ? "Desactivar" : "Activar" ?>
</a>
</td>
</tr>
<?php endforeach; ?>

<?php if (!$categorias): ?>
<tr><td colspan="5" class="text-center">No hay categorías registradas.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>

</div>
</body>
</html>
