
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

// Eliminar producto
if (isset($_GET["eliminar"])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM productos WHERE id_producto = ?");
        $stmt->execute([(int)$_GET["eliminar"]]);
        header("Location: productos.php?mensaje=eliminado");
        exit();
    } catch (PDOException $e) {
        $mensaje = "No se puede eliminar este producto porque podría estar relacionado con compras o ventas.";
    }
}

// Registrar o actualizar
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = $_POST["id_producto"] ?? "";
    $codigo = trim($_POST["codigo"]);
    $nombre = trim($_POST["nombre"]);
    $descripcion = trim($_POST["descripcion"]);
    $id_categoria = (int)$_POST["id_categoria"];
    $id_proveedor = $_POST["id_proveedor"] !== "" ? (int)$_POST["id_proveedor"] : null;
    $precio_compra = (float)$_POST["precio_compra"];
    $precio_venta = (float)$_POST["precio_venta"];
    $stock = (int)$_POST["stock"];
    $stock_minimo = (int)$_POST["stock_minimo"];

    if ($nombre === "" || $id_categoria <= 0 || $precio_venta < 0 ||
        $precio_compra < 0 || $stock < 0 || $stock_minimo < 0) {
        $mensaje = "Completa correctamente los campos obligatorios.";
    } else {
        try {
            if ($id !== "") {
                $sql = "UPDATE productos SET
                    codigo=?, nombre=?, descripcion=?, id_categoria=?,
                    id_proveedor=?, precio_compra=?, precio_venta=?,
                    stock=?, stock_minimo=?
                    WHERE id_producto=?";

                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    $codigo ?: null, $nombre, $descripcion, $id_categoria,
                    $id_proveedor, $precio_compra, $precio_venta,
                    $stock, $stock_minimo, (int)$id
                ]);
            } else {
                $sql = "INSERT INTO productos
                    (codigo, nombre, descripcion, id_categoria, id_proveedor,
                    precio_compra, precio_venta, stock, stock_minimo)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    $codigo ?: null, $nombre, $descripcion, $id_categoria,
                    $id_proveedor, $precio_compra, $precio_venta,
                    $stock, $stock_minimo
                ]);
            }

            header("Location: productos.php?mensaje=guardado");
            exit();

        } catch (PDOException $e) {
            $mensaje = "No se pudo guardar. Verifica que el código no esté repetido.";
        }
    }
}

// Cargar producto para editar
if (isset($_GET["editar"])) {
    $stmt = $pdo->prepare("SELECT * FROM productos WHERE id_producto=?");
    $stmt->execute([(int)$_GET["editar"]]);
    $editar = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Listas para los select
$categorias = $pdo->query(
    "SELECT id_categoria, nombre FROM categorias WHERE estado=1 ORDER BY nombre"
)->fetchAll(PDO::FETCH_ASSOC);

$proveedores = $pdo->query(
    "SELECT id_proveedor, nombre FROM proveedores WHERE estado=1 ORDER BY nombre"
)->fetchAll(PDO::FETCH_ASSOC);

// Listado de productos
$productos = $pdo->query("
    SELECT p.*, c.nombre AS categoria,
           pr.nombre AS proveedor
    FROM productos p
    INNER JOIN categorias c ON p.id_categoria=c.id_categoria
    LEFT JOIN proveedores pr ON p.id_proveedor=pr.id_proveedor
    ORDER BY p.id_producto DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET["mensaje"])) {
    $mensaje = $_GET["mensaje"] === "guardado"
        ? "Producto guardado correctamente."
        : "Producto eliminado correctamente.";
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Productos | Tienda Merary</title>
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
        <h3><i class="bi bi-box-seam"></i> Gestión de productos</h3>
        <p class="mb-0">Administración de inventario - Tienda Merary</p>
    </div>
    <a href="dashboard.php" class="btn btn-light mt-2">
        <i class="bi bi-house"></i> Regresar al inicio
    </a>
</div>

<?php if ($mensaje): ?>
<div class="alert alert-info"><?= htmlspecialchars($mensaje) ?></div>
<?php endif; ?>

<div class="card p-4 mb-4">
<h5 class="mb-3"><?= $editar ? "Editar producto" : "Registrar nuevo producto" ?></h5>

<form method="POST">
<input type="hidden" name="id_producto" value="<?= $editar["id_producto"] ?? "" ?>">

<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label">Código</label>
        <input type="text" name="codigo" class="form-control"
        value="<?= htmlspecialchars($editar["codigo"] ?? "") ?>">
    </div>

    <div class="col-md-4">
        <label class="form-label">Nombre *</label>
        <input type="text" name="nombre" class="form-control" required
        value="<?= htmlspecialchars($editar["nombre"] ?? "") ?>">
    </div>

    <div class="col-md-4">
        <label class="form-label">Categoría *</label>
        <select name="id_categoria" class="form-select" required>
            <option value="">Seleccione</option>
            <?php foreach ($categorias as $c): ?>
            <option value="<?= $c["id_categoria"] ?>"
            <?= (($editar["id_categoria"] ?? "") == $c["id_categoria"]) ? "selected" : "" ?>>
                <?= htmlspecialchars($c["nombre"]) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label">Proveedor</label>
        <select name="id_proveedor" class="form-select">
            <option value="">Sin proveedor</option>
            <?php foreach ($proveedores as $p): ?>
            <option value="<?= $p["id_proveedor"] ?>"
            <?= (($editar["id_proveedor"] ?? "") == $p["id_proveedor"]) ? "selected" : "" ?>>
                <?= htmlspecialchars($p["nombre"]) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-md-8">
        <label class="form-label">Descripción</label>
        <input type="text" name="descripcion" class="form-control"
        value="<?= htmlspecialchars($editar["descripcion"] ?? "") ?>">
    </div>

    <div class="col-md-3">
        <label class="form-label">Precio de compra *</label>
        <input type="number" name="precio_compra" class="form-control"
        min="0" step="0.01" required
        value="<?= htmlspecialchars((string)($editar["precio_compra"] ?? "0.00")) ?>">
    </div>

    <div class="col-md-3">
        <label class="form-label">Precio de venta *</label>
        <input type="number" name="precio_venta" class="form-control"
        min="0" step="0.01" required
        value="<?= htmlspecialchars((string)($editar["precio_venta"] ?? "")) ?>">
    </div>

    <div class="col-md-3">
        <label class="form-label">Existencias *</label>
        <input type="number" name="stock" class="form-control"
        min="0" required
        value="<?= htmlspecialchars((string)($editar["stock"] ?? "0")) ?>">
    </div>

    <div class="col-md-3">
        <label class="form-label">Stock mínimo</label>
        <input type="number" name="stock_minimo" class="form-control"
        min="0" value="<?= htmlspecialchars((string)($editar["stock_minimo"] ?? "5")) ?>">
    </div>

    <div class="col-12">
        <button class="btn btn-merary">
            <i class="bi bi-save"></i> Guardar producto
        </button>
        <?php if ($editar): ?>
        <a href="productos.php" class="btn btn-secondary">Cancelar edición</a>
        <?php endif; ?>
    </div>
</div>
</form>
</div>

<div class="card p-4">
<h5 class="mb-3">Productos registrados</h5>
<div class="table-responsive">
<table class="table table-hover align-middle">
<thead class="table-dark">
<tr>
<th>ID</th><th>Código</th><th>Producto</th><th>Categoría</th>
<th>Proveedor</th><th>Compra</th><th>Venta</th><th>Stock</th><th>Acciones</th>
</tr>
</thead>
<tbody>
<?php foreach ($productos as $p): ?>
<tr>
<td><?= $p["id_producto"] ?></td>
<td><?= htmlspecialchars($p["codigo"] ?? "") ?></td>
<td><?= htmlspecialchars($p["nombre"]) ?></td>
<td><?= htmlspecialchars($p["categoria"]) ?></td>
<td><?= htmlspecialchars($p["proveedor"] ?? "Sin proveedor") ?></td>
<td>$<?= number_format($p["precio_compra"],2) ?></td>
<td>$<?= number_format($p["precio_venta"],2) ?></td>
<td>
<span class="badge <?= $p["stock"] <= $p["stock_minimo"] ? "bg-danger" : "bg-success" ?>">
<?= $p["stock"] ?>
</span>
</td>
<td class="text-nowrap">
<a href="productos.php?editar=<?= $p["id_producto"] ?>" class="btn btn-warning btn-sm">
<i class="bi bi-pencil"></i>
</a>
<a href="productos.php?eliminar=<?= $p["id_producto"] ?>"
class="btn btn-danger btn-sm"
onclick="return confirm('¿Deseas eliminar este producto?')">
<i class="bi bi-trash"></i>
</a>
</td>
</tr>
<?php endforeach; ?>
<?php if (!$productos): ?>
<tr><td colspan="9" class="text-center">No hay productos registrados.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>

</div>
</body>
</html>
