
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

// Activar o desactivar proveedor
if (isset($_GET["estado"])) {
    $stmt = $pdo->prepare(
        "UPDATE proveedores SET estado = IF(estado=1,0,1) WHERE id_proveedor=?"
    );
    $stmt->execute([(int)$_GET["estado"]]);
    header("Location: proveedores.php?mensaje=estado");
    exit();
}

// Registrar o actualizar proveedor
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = $_POST["id_proveedor"] ?? "";
    $nombre = trim($_POST["nombre"]);
    $telefono = trim($_POST["telefono"]);
    $correo = trim($_POST["correo"]);
    $direccion = trim($_POST["direccion"]);

    if ($nombre === "") {
        $mensaje = "El nombre del proveedor es obligatorio.";
    } elseif ($correo !== "" && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $mensaje = "El correo electrónico no es válido.";
    } else {
        if ($id !== "") {
            $stmt = $pdo->prepare("
                UPDATE proveedores
                SET nombre=?, telefono=?, correo=?, direccion=?
                WHERE id_proveedor=?
            ");

            $stmt->execute([
                $nombre, $telefono, $correo ?: null,
                $direccion, (int)$id
            ]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO proveedores
                (nombre, telefono, correo, direccion)
                VALUES (?,?,?,?)
            ");

            $stmt->execute([
                $nombre, $telefono, $correo ?: null, $direccion
            ]);
        }

        header("Location: proveedores.php?mensaje=guardado");
        exit();
    }
}

// Consultar proveedor para editar
if (isset($_GET["editar"])) {
    $stmt = $pdo->prepare(
        "SELECT * FROM proveedores WHERE id_proveedor=?"
    );
    $stmt->execute([(int)$_GET["editar"]]);
    $editar = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Listado de proveedores
$proveedores = $pdo->query("
    SELECT * FROM proveedores ORDER BY id_proveedor DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET["mensaje"])) {
    $mensaje = $_GET["mensaje"] === "estado"
        ? "Estado del proveedor actualizado."
        : "Proveedor guardado correctamente.";
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Proveedores | Tienda Merary</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

<style>
body{
    background:#f4f6f9;
    font-family:Arial,sans-serif;
}
.header{
    background:#172033;
    color:white;
    padding:22px;
    border-radius:12px;
}
.card{
    border:0;
    border-radius:14px;
    box-shadow:0 3px 14px #00000012;
}
.btn-merary{
    background:#ff9f43;
    color:#172033;
    font-weight:bold;
}
.btn-merary:hover{
    background:#ed8c30;
    color:#172033;
}
</style>
</head>

<body>

<div class="container py-4">

    <!-- ENCABEZADO -->
    <div class="header mb-4 d-flex justify-content-between align-items-center flex-wrap">
        <div>
            <h3><i class="bi bi-truck"></i> Gestión de proveedores</h3>
            <p class="mb-0">Administración de proveedores - Tienda Merary</p>
        </div>

        <a href="dashboard.php" class="btn btn-light mt-2">
            <i class="bi bi-house"></i> Regresar al inicio
        </a>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-info">
            <?= htmlspecialchars($mensaje) ?>
        </div>
    <?php endif; ?>

    <!-- FORMULARIO -->
    <div class="card p-4 mb-4">

        <h5 class="mb-3">
            <?= $editar ? "Editar proveedor" : "Registrar nuevo proveedor" ?>
        </h5>

        <form method="POST">

            <input type="hidden" name="id_proveedor"
            value="<?= $editar["id_proveedor"] ?? "" ?>">

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Nombre del proveedor *</label>
                    <input type="text" name="nombre" class="form-control"
                    required
                    value="<?= htmlspecialchars($editar["nombre"] ?? "") ?>"
                    placeholder="Nombre del proveedor">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Teléfono</label>
                    <input type="text" name="telefono" class="form-control"
                    value="<?= htmlspecialchars($editar["telefono"] ?? "") ?>"
                    placeholder="Ejemplo: 7777-1111">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Correo electrónico</label>
                    <input type="email" name="correo" class="form-control"
                    value="<?= htmlspecialchars($editar["correo"] ?? "") ?>"
                    placeholder="proveedor@correo.com">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Dirección</label>
                    <input type="text" name="direccion" class="form-control"
                    value="<?= htmlspecialchars($editar["direccion"] ?? "") ?>"
                    placeholder="Dirección del proveedor">
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-merary">
                        <i class="bi bi-save"></i> Guardar proveedor
                    </button>

                    <?php if ($editar): ?>
                        <a href="proveedores.php" class="btn btn-secondary">
                            Cancelar edición
                        </a>
                    <?php endif; ?>
                </div>

            </div>
        </form>
    </div>

    <!-- TABLA -->
    <div class="card p-4">

        <h5 class="mb-3">Proveedores registrados</h5>

        <div class="table-responsive">
            <table class="table table-hover align-middle">

                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th>Teléfono</th>
                        <th>Correo</th>
                        <th>Dirección</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($proveedores as $p): ?>
                    <tr>
                        <td><?= $p["id_proveedor"] ?></td>

                        <td><?= htmlspecialchars($p["nombre"]) ?></td>

                        <td><?= htmlspecialchars($p["telefono"] ?? "") ?></td>

                        <td><?= htmlspecialchars($p["correo"] ?? "") ?></td>

                        <td><?= htmlspecialchars($p["direccion"] ?? "") ?></td>

                        <td>
                            <span class="badge <?= $p["estado"] ? "bg-success" : "bg-secondary" ?>">
                                <?= $p["estado"] ? "Activo" : "Inactivo" ?>
                            </span>
                        </td>

                        <td class="text-nowrap">

                            <a href="proveedores.php?editar=<?= $p["id_proveedor"] ?>"
                            class="btn btn-warning btn-sm">
                                <i class="bi bi-pencil"></i> Editar
                            </a>

                            <a href="proveedores.php?estado=<?= $p["id_proveedor"] ?>"
                            class="btn btn-secondary btn-sm"
                            onclick="return confirm('¿Deseas cambiar el estado de este proveedor?')">
                                <i class="bi bi-arrow-repeat"></i>
                                <?= $p["estado"] ? "Desactivar" : "Activar" ?>
                            </a>

                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$proveedores): ?>
                    <tr>
                        <td colspan="7" class="text-center">
                            No hay proveedores registrados.
                        </td>
                    </tr>
                <?php endif; ?>

                </tbody>
            </table>
        </div>
    </div>

</div>
</body>
</html>
