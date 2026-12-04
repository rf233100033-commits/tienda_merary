<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit();
}

require_once "config/conexion.php";
$pdo = $conexion;

$mensaje = "";
$tipoMensaje = "info";
$editar = null;

// Eliminar cliente
if (isset($_GET["eliminar"])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM clientes WHERE id_cliente = ?");
        $stmt->execute([(int)$_GET["eliminar"]]);
        header("Location: clientes.php?mensaje=eliminado");
        exit();
    } catch (PDOException $e) {
        $mensaje = "No se pudo eliminar este cliente.";
        $tipoMensaje = "danger";
    }
}

// Registrar o actualizar cliente
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = $_POST["id_cliente"] ?? "";
    $nombre = trim($_POST["nombre"] ?? "");
    $dui = trim($_POST["dui"] ?? "");
    $telefono = trim($_POST["telefono"] ?? "");
    $correo = trim($_POST["correo"] ?? "");
    $direccion = trim($_POST["direccion"] ?? "");

    if ($nombre === "") {
        $mensaje = "El nombre del cliente es obligatorio.";
        $tipoMensaje = "danger";
    } elseif ($correo !== "" && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $mensaje = "El correo electrónico no es válido.";
        $tipoMensaje = "danger";
    } else {
        try {
            if ($id !== "") {
                $stmt = $pdo->prepare("
                    UPDATE clientes
                    SET nombre = ?, dui = ?, telefono = ?, correo = ?, direccion = ?
                    WHERE id_cliente = ?
                ");
                $stmt->execute([
                    $nombre,
                    $dui !== "" ? $dui : null,
                    $telefono !== "" ? $telefono : null,
                    $correo !== "" ? $correo : null,
                    $direccion !== "" ? $direccion : null,
                    (int)$id
                ]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO clientes
                    (nombre, dui, telefono, correo, direccion)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $nombre,
                    $dui !== "" ? $dui : null,
                    $telefono !== "" ? $telefono : null,
                    $correo !== "" ? $correo : null,
                    $direccion !== "" ? $direccion : null
                ]);
            }

            header("Location: clientes.php?mensaje=guardado");
            exit();
        } catch (PDOException $e) {
            $mensaje = "No se pudo guardar el cliente. Verifica que el DUI no esté duplicado.";
            $tipoMensaje = "danger";
        }
    }

    if ($tipoMensaje === "danger") {
        $editar = [
            "id_cliente" => $id,
            "nombre" => $nombre,
            "dui" => $dui,
            "telefono" => $telefono,
            "correo" => $correo,
            "direccion" => $direccion,
        ];
    }
}

// Consultar cliente para editar
if (isset($_GET["editar"]) && $editar === null) {
    $stmt = $pdo->prepare("SELECT * FROM clientes WHERE id_cliente = ?");
    $stmt->execute([(int)$_GET["editar"]]);
    $editar = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Listado de clientes
$clientes = $pdo->query("
    SELECT * FROM clientes ORDER BY id_cliente DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET["mensaje"])) {
    $mensaje = $_GET["mensaje"] === "eliminado"
        ? "Cliente eliminado correctamente."
        : "Cliente guardado correctamente.";
    $tipoMensaje = "info";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Clientes | Tienda Merary</title>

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

    <div class="header mb-4 d-flex justify-content-between align-items-center flex-wrap">
        <div>
            <h3><i class="bi bi-people"></i> Gestión de clientes</h3>
            <p class="mb-0">Administración de clientes - Tienda Merary</p>
        </div>

        <a href="dashboard.php" class="btn btn-light mt-2">
            <i class="bi bi-house"></i> Regresar al inicio
        </a>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?= htmlspecialchars($tipoMensaje) ?>">
            <?= htmlspecialchars($mensaje) ?>
        </div>
    <?php endif; ?>

    <!-- FORMULARIO -->
    <div class="card p-4 mb-4">
        <h5 class="mb-3">
            <?= !empty($editar["id_cliente"]) ? "Editar cliente" : "Registrar nuevo cliente" ?>
        </h5>

        <form method="POST">
            <input type="hidden" name="id_cliente" value="<?= htmlspecialchars((string)($editar["id_cliente"] ?? "")) ?>">

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Nombre completo *</label>
                    <input type="text" name="nombre" class="form-control" required
                           value="<?= htmlspecialchars($editar["nombre"] ?? "") ?>"
                           placeholder="Nombre del cliente">
                </div>

                <div class="col-md-3">
                    <label class="form-label">DUI</label>
                    <input type="text" name="dui" class="form-control" maxlength="10"
                           value="<?= htmlspecialchars($editar["dui"] ?? "") ?>"
                           placeholder="00000000-0">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Teléfono</label>
                    <input type="text" name="telefono" class="form-control" maxlength="20"
                           value="<?= htmlspecialchars($editar["telefono"] ?? "") ?>"
                           placeholder="7777-0000">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Correo electrónico</label>
                    <input type="email" name="correo" class="form-control"
                           value="<?= htmlspecialchars($editar["correo"] ?? "") ?>"
                           placeholder="cliente@correo.com">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Dirección</label>
                    <input type="text" name="direccion" class="form-control"
                           value="<?= htmlspecialchars($editar["direccion"] ?? "") ?>"
                           placeholder="Dirección del cliente">
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-merary">
                        <i class="bi bi-save"></i> Guardar cliente
                    </button>

                    <?php if (!empty($editar["id_cliente"])): ?>
                        <a href="clientes.php" class="btn btn-secondary">
                            Cancelar edición
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- TABLA -->
    <div class="card p-4">
        <h5 class="mb-3">Clientes registrados</h5>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th>DUI</th>
                        <th>Teléfono</th>
                        <th>Correo</th>
                        <th>Dirección</th>
                        <th>Registro</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($clientes as $c): ?>
                    <tr>
                        <td><?= $c["id_cliente"] ?></td>
                        <td><?= htmlspecialchars($c["nombre"]) ?></td>
                        <td><?= htmlspecialchars($c["dui"] ?? "") ?></td>
                        <td><?= htmlspecialchars($c["telefono"] ?? "") ?></td>
                        <td><?= htmlspecialchars($c["correo"] ?? "") ?></td>
                        <td><?= htmlspecialchars($c["direccion"] ?? "") ?></td>
                        <td><?= date("d/m/Y", strtotime($c["fecha_registro"])) ?></td>
                        <td class="text-nowrap">
                            <a href="clientes.php?editar=<?= $c["id_cliente"] ?>"
                               class="btn btn-warning btn-sm">
                                <i class="bi bi-pencil"></i> Editar
                            </a>
                            <a href="clientes.php?eliminar=<?= $c["id_cliente"] ?>"
                               class="btn btn-danger btn-sm"
                               onclick="return confirm('¿Deseas eliminar este cliente?')">
                                <i class="bi bi-trash"></i> Eliminar
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$clientes): ?>
                    <tr>
                        <td colspan="8" class="text-center">
                            No hay clientes registrados.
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
