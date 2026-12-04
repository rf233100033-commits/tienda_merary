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

// Activar o desactivar empleado
if (isset($_GET["estado"])) {
    $stmt = $pdo->prepare(
        "UPDATE empleados SET estado = IF(estado = 1, 0, 1) WHERE id_empleado = ?"
    );
    $stmt->execute([(int)$_GET["estado"]]);
    header("Location: empleados.php?mensaje=estado");
    exit();
}

// Registrar o actualizar empleado
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = $_POST["id_empleado"] ?? "";
    $nombre = trim($_POST["nombre"] ?? "");
    $dui = trim($_POST["dui"] ?? "");
    $telefono = trim($_POST["telefono"] ?? "");
    $correo = trim($_POST["correo"] ?? "");
    $cargo = trim($_POST["cargo"] ?? "");
    $salario = $_POST["salario"] !== "" ? (float)$_POST["salario"] : 0.00;
    $fecha_contratacion = trim($_POST["fecha_contratacion"] ?? "");

    if ($nombre === "") {
        $mensaje = "El nombre del empleado es obligatorio.";
        $tipoMensaje = "danger";
    } elseif ($correo !== "" && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $mensaje = "El correo electrónico no es válido.";
        $tipoMensaje = "danger";
    } elseif ($salario < 0) {
        $mensaje = "El salario no puede ser negativo.";
        $tipoMensaje = "danger";
    } else {
        try {
            if ($id !== "") {
                $stmt = $pdo->prepare("
                    UPDATE empleados
                    SET nombre = ?, dui = ?, telefono = ?, correo = ?,
                        cargo = ?, salario = ?, fecha_contratacion = ?
                    WHERE id_empleado = ?
                ");
                $stmt->execute([
                    $nombre,
                    $dui !== "" ? $dui : null,
                    $telefono !== "" ? $telefono : null,
                    $correo !== "" ? $correo : null,
                    $cargo !== "" ? $cargo : null,
                    $salario,
                    $fecha_contratacion !== "" ? $fecha_contratacion : null,
                    (int)$id
                ]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO empleados
                    (nombre, dui, telefono, correo, cargo, salario, fecha_contratacion)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $nombre,
                    $dui !== "" ? $dui : null,
                    $telefono !== "" ? $telefono : null,
                    $correo !== "" ? $correo : null,
                    $cargo !== "" ? $cargo : null,
                    $salario,
                    $fecha_contratacion !== "" ? $fecha_contratacion : null
                ]);
            }

            header("Location: empleados.php?mensaje=guardado");
            exit();
        } catch (PDOException $e) {
            $mensaje = "No se pudo guardar el empleado. Verifica que el DUI no esté duplicado.";
            $tipoMensaje = "danger";
            $editar = [
                "id_empleado" => $id,
                "nombre" => $nombre,
                "dui" => $dui,
                "telefono" => $telefono,
                "correo" => $correo,
                "cargo" => $cargo,
                "salario" => $salario,
                "fecha_contratacion" => $fecha_contratacion,
            ];
        }
    }

    if ($tipoMensaje === "danger" && $editar === null) {
        $editar = [
            "id_empleado" => $id,
            "nombre" => $nombre,
            "dui" => $dui,
            "telefono" => $telefono,
            "correo" => $correo,
            "cargo" => $cargo,
            "salario" => $salario,
            "fecha_contratacion" => $fecha_contratacion,
        ];
    }
}

// Consultar empleado para editar
if (isset($_GET["editar"]) && $editar === null) {
    $stmt = $pdo->prepare("SELECT * FROM empleados WHERE id_empleado = ?");
    $stmt->execute([(int)$_GET["editar"]]);
    $editar = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Listado de empleados
$empleados = $pdo->query("
    SELECT * FROM empleados ORDER BY id_empleado DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET["mensaje"])) {
    $mensaje = $_GET["mensaje"] === "estado"
        ? "Estado del empleado actualizado."
        : "Empleado guardado correctamente.";
    $tipoMensaje = "info";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Empleados | Tienda Merary</title>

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
            <h3><i class="bi bi-person-badge"></i> Gestión de empleados</h3>
            <p class="mb-0">Administración de personal - Tienda Merary</p>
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
            <?= !empty($editar["id_empleado"]) ? "Editar empleado" : "Registrar nuevo empleado" ?>
        </h5>

        <form method="POST">
            <input type="hidden" name="id_empleado" value="<?= htmlspecialchars((string)($editar["id_empleado"] ?? "")) ?>">

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Nombre completo *</label>
                    <input type="text" name="nombre" class="form-control" required
                           value="<?= htmlspecialchars($editar["nombre"] ?? "") ?>"
                           placeholder="Nombre completo del empleado">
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

                <div class="col-md-4">
                    <label class="form-label">Correo electrónico</label>
                    <input type="email" name="correo" class="form-control"
                           value="<?= htmlspecialchars($editar["correo"] ?? "") ?>"
                           placeholder="empleado@merary.com">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Cargo</label>
                    <input type="text" name="cargo" class="form-control"
                           value="<?= htmlspecialchars($editar["cargo"] ?? "") ?>"
                           placeholder="Ej: Vendedor, Cajero">
                </div>

                <div class="col-md-2">
                    <label class="form-label">Salario ($)</label>
                    <input type="number" name="salario" class="form-control"
                           min="0" step="0.01"
                           value="<?= htmlspecialchars((string)($editar["salario"] ?? "0.00")) ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Fecha de contratación</label>
                    <input type="date" name="fecha_contratacion" class="form-control"
                           value="<?= htmlspecialchars($editar["fecha_contratacion"] ?? "") ?>">
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-merary">
                        <i class="bi bi-save"></i> Guardar empleado
                    </button>

                    <?php if (!empty($editar["id_empleado"])): ?>
                        <a href="empleados.php" class="btn btn-secondary">
                            Cancelar edición
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>

    <!-- TABLA -->
    <div class="card p-4">
        <h5 class="mb-3">Empleados registrados</h5>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th>DUI</th>
                        <th>Teléfono</th>
                        <th>Correo</th>
                        <th>Cargo</th>
                        <th>Salario</th>
                        <th>Contratación</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($empleados as $e): ?>
                    <tr>
                        <td><?= $e["id_empleado"] ?></td>
                        <td><?= htmlspecialchars($e["nombre"]) ?></td>
                        <td><?= htmlspecialchars($e["dui"] ?? "") ?></td>
                        <td><?= htmlspecialchars($e["telefono"] ?? "") ?></td>
                        <td><?= htmlspecialchars($e["correo"] ?? "") ?></td>
                        <td><?= htmlspecialchars($e["cargo"] ?? "") ?></td>
                        <td>$<?= number_format((float)$e["salario"], 2) ?></td>
                        <td><?= htmlspecialchars($e["fecha_contratacion"] ?? "") ?></td>
                        <td>
                            <span class="badge <?= $e["estado"] ? "bg-success" : "bg-secondary" ?>">
                                <?= $e["estado"] ? "Activo" : "Inactivo" ?>
                            </span>
                        </td>
                        <td class="text-nowrap">
                            <a href="empleados.php?editar=<?= $e["id_empleado"] ?>"
                               class="btn btn-warning btn-sm">
                                <i class="bi bi-pencil"></i> Editar
                            </a>
                            <a href="empleados.php?estado=<?= $e["id_empleado"] ?>"
                               class="btn btn-secondary btn-sm"
                               onclick="return confirm('¿Deseas cambiar el estado de este empleado?')">
                                <i class="bi bi-arrow-repeat"></i>
                                <?= $e["estado"] ? "Desactivar" : "Activar" ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$empleados): ?>
                    <tr>
                        <td colspan="10" class="text-center">
                            No hay empleados registrados.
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
