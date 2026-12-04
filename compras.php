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

// Obtener empleado asociado al usuario actual (si existe)
$stmtUsr = $pdo->prepare("SELECT id_empleado FROM usuarios WHERE id_usuario = ?");
$stmtUsr->execute([(int)$_SESSION["id_usuario"]]);
$empleadoActual = $stmtUsr->fetchColumn() ?: "";

// Anular compra y revertir stock
if (isset($_GET["anular"])) {
    $idAnular = (int)$_GET["anular"];
    try {
        $pdo->beginTransaction();

        $stmtCompra = $pdo->prepare("SELECT * FROM compras WHERE id_compra = ? FOR UPDATE");
        $stmtCompra->execute([$idAnular]);
        $compra = $stmtCompra->fetch(PDO::FETCH_ASSOC);

        if (!$compra) {
            throw new RuntimeException("La compra no existe.");
        }
        if ($compra["estado"] === "Anulada") {
            throw new RuntimeException("Esta compra ya se encuentra anulada.");
        }

        $stmtDet = $pdo->prepare("SELECT id_producto, cantidad FROM detalle_compras WHERE id_compra = ?");
        $stmtDet->execute([$idAnular]);
        $detalles = $stmtDet->fetchAll(PDO::FETCH_ASSOC);

        $porProducto = [];
        foreach ($detalles as $d) {
            $pid = (int)$d["id_producto"];
            $porProducto[$pid] = ($porProducto[$pid] ?? 0) + (int)$d["cantidad"];
        }

        $stmtProd = $pdo->prepare("SELECT nombre, stock FROM productos WHERE id_producto = ? FOR UPDATE");
        $stmtUpdStock = $pdo->prepare("UPDATE productos SET stock = stock - ? WHERE id_producto = ?");

        foreach ($porProducto as $pid => $cantRevertir) {
            $stmtProd->execute([$pid]);
            $prod = $stmtProd->fetch(PDO::FETCH_ASSOC);
            if (!$prod || (int)$prod["stock"] < $cantRevertir) {
                $nombreProd = $prod["nombre"] ?? ("ID " . $pid);
                throw new RuntimeException(
                    "No se puede anular la compra porque el producto '{$nombreProd}' no tiene suficiente stock para revertir."
                );
            }
            $stmtUpdStock->execute([$cantRevertir, $pid]);
        }

        $pdo->prepare("UPDATE compras SET estado = 'Anulada' WHERE id_compra = ?")
            ->execute([$idAnular]);

        $pdo->commit();
        header("Location: compras.php?mensaje=anulada");
        exit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $mensaje = $e->getMessage();
        $tipoMensaje = "danger";
    }
}

// Registrar nueva compra
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id_proveedor = (int)($_POST["id_proveedor"] ?? 0);
    $id_empleado = ($_POST["id_empleado"] ?? "") !== "" ? (int)$_POST["id_empleado"] : null;
    $numero_documento = trim($_POST["numero_documento"] ?? "");
    $fecha_input = trim($_POST["fecha_compra"] ?? "");
    $fecha_compra = $fecha_input !== ""
        ? date("Y-m-d H:i:s", strtotime($fecha_input))
        : date("Y-m-d H:i:s");

    $productosIds = $_POST["id_producto"] ?? [];
    $cantidades = $_POST["cantidad"] ?? [];
    $precios = $_POST["precio_compra"] ?? [];

    $items = [];
    $totalCompra = 0.0;

    if (is_array($productosIds)) {
        for ($i = 0; $i < count($productosIds); $i++) {
            $pid = (int)($productosIds[$i] ?? 0);
            $cant = (int)($cantidades[$i] ?? 0);
            $precio = (float)($precios[$i] ?? -1);

            if ($pid <= 0 && $cant <= 0) {
                continue;
            }
            if ($pid <= 0 || $cant <= 0 || $precio < 0) {
                $mensaje = "Verifica que todos los productos tengan cantidad mayor a 0 y precio válido.";
                $tipoMensaje = "danger";
                break;
            }

            $subtotal = round($cant * $precio, 2);
            $totalCompra += $subtotal;
            $items[] = [
                "id_producto" => $pid,
                "cantidad" => $cant,
                "precio_compra" => $precio,
                "subtotal" => $subtotal,
            ];
        }
    }

    if ($tipoMensaje !== "danger") {
        if ($id_proveedor <= 0) {
            $mensaje = "Debes seleccionar un proveedor.";
            $tipoMensaje = "danger";
        } elseif (empty($items)) {
            $mensaje = "Agrega al menos un producto a la compra.";
            $tipoMensaje = "danger";
        } else {
            try {
                $pdo->beginTransaction();

                $stmtCab = $pdo->prepare("
                    INSERT INTO compras
                    (id_proveedor, id_empleado, fecha_compra, numero_documento, total, estado)
                    VALUES (?, ?, ?, ?, ?, 'Registrada')
                ");
                $stmtCab->execute([
                    $id_proveedor,
                    $id_empleado,
                    $fecha_compra,
                    $numero_documento !== "" ? $numero_documento : null,
                    round($totalCompra, 2)
                ]);
                $idCompra = (int)$pdo->lastInsertId();

                $stmtDet = $pdo->prepare("
                    INSERT INTO detalle_compras
                    (id_compra, id_producto, cantidad, precio_compra, subtotal)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmtUpdProd = $pdo->prepare("
                    UPDATE productos
                    SET stock = stock + ?, precio_compra = ?
                    WHERE id_producto = ?
                ");

                foreach ($items as $item) {
                    $stmtDet->execute([
                        $idCompra,
                        $item["id_producto"],
                        $item["cantidad"],
                        $item["precio_compra"],
                        $item["subtotal"]
                    ]);
                    $stmtUpdProd->execute([
                        $item["cantidad"],
                        $item["precio_compra"],
                        $item["id_producto"]
                    ]);
                }

                $pdo->commit();
                header("Location: compras.php?mensaje=guardado&ver=" . $idCompra);
                exit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $mensaje = "Error al registrar la compra: " . $e->getMessage();
                $tipoMensaje = "danger";
            }
        }
    }
}

// Ver detalle de una compra
$compraDetalle = null;
$itemsDetalle = [];
if (isset($_GET["ver"])) {
    $idVer = (int)$_GET["ver"];
    $stmtVer = $pdo->prepare("
        SELECT c.*, p.nombre AS proveedor, e.nombre AS empleado
        FROM compras c
        INNER JOIN proveedores p ON c.id_proveedor = p.id_proveedor
        LEFT JOIN empleados e ON c.id_empleado = e.id_empleado
        WHERE c.id_compra = ?
    ");
    $stmtVer->execute([$idVer]);
    $compraDetalle = $stmtVer->fetch(PDO::FETCH_ASSOC);

    if ($compraDetalle) {
        $stmtItems = $pdo->prepare("
            SELECT dc.*, pr.codigo, pr.nombre AS producto
            FROM detalle_compras dc
            INNER JOIN productos pr ON dc.id_producto = pr.id_producto
            WHERE dc.id_compra = ?
        ");
        $stmtItems->execute([$idVer]);
        $itemsDetalle = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Catálogos para selects
$proveedores = $pdo->query("
    SELECT id_proveedor, nombre FROM proveedores WHERE estado = 1 ORDER BY nombre
")->fetchAll(PDO::FETCH_ASSOC);

$empleados = $pdo->query("
    SELECT id_empleado, nombre, cargo FROM empleados WHERE estado = 1 ORDER BY nombre
")->fetchAll(PDO::FETCH_ASSOC);

$productos = $pdo->query("
    SELECT id_producto, codigo, nombre, precio_compra, stock
    FROM productos
    WHERE estado = 1
    ORDER BY nombre
")->fetchAll(PDO::FETCH_ASSOC);

// Listado de compras
$compras = $pdo->query("
    SELECT c.*, p.nombre AS proveedor, e.nombre AS empleado
    FROM compras c
    INNER JOIN proveedores p ON c.id_proveedor = p.id_proveedor
    LEFT JOIN empleados e ON c.id_empleado = e.id_empleado
    ORDER BY c.id_compra DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET["mensaje"])) {
    if ($_GET["mensaje"] === "guardado") {
        $mensaje = "Compra registrada correctamente y stock actualizado.";
    } elseif ($_GET["mensaje"] === "anulada") {
        $mensaje = "Compra anulada y existencias revertidas.";
    }
    $tipoMensaje = "info";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Compras | Tienda Merary</title>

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
@media print {
    .no-print { display: none !important; }
}
</style>
</head>

<body>
<div class="container py-4">

    <div class="header mb-4 d-flex justify-content-between align-items-center flex-wrap no-print">
        <div>
            <h3><i class="bi bi-cart-plus"></i> Gestión de compras</h3>
            <p class="mb-0">Registro de abastecimiento e inventario - Tienda Merary</p>
        </div>

        <a href="dashboard.php" class="btn btn-light mt-2">
            <i class="bi bi-house"></i> Regresar al inicio
        </a>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?= htmlspecialchars($tipoMensaje) ?> no-print">
            <?= htmlspecialchars($mensaje) ?>
        </div>
    <?php endif; ?>

    <?php if ($compraDetalle): ?>
    <!-- DETALLE DE COMPRA -->
    <div class="card p-4 mb-4 border border-warning">
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
            <h5 class="mb-0">
                <i class="bi bi-receipt"></i> Detalle de compra #<?= $compraDetalle["id_compra"] ?>
            </h5>
            <div class="no-print">
                <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
                    <i class="bi bi-printer"></i> Imprimir
                </button>
                <a href="compras.php" class="btn btn-secondary btn-sm">
                    <i class="bi bi-x-lg"></i> Cerrar
                </a>
            </div>
        </div>

        <div class="row g-2 mb-3 small">
            <div class="col-md-3"><strong>Proveedor:</strong> <?= htmlspecialchars($compraDetalle["proveedor"]) ?></div>
            <div class="col-md-3"><strong>Empleado:</strong> <?= htmlspecialchars($compraDetalle["empleado"] ?? "No asignado") ?></div>
            <div class="col-md-3"><strong>Documento:</strong> <?= htmlspecialchars($compraDetalle["numero_documento"] ?? "N/A") ?></div>
            <div class="col-md-3"><strong>Fecha:</strong> <?= date("d/m/Y H:i", strtotime($compraDetalle["fecha_compra"])) ?></div>
        </div>

        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-2">
                <thead class="table-light">
                    <tr>
                        <th>Código</th>
                        <th>Producto</th>
                        <th class="text-center">Cantidad</th>
                        <th class="text-end">Precio compra</th>
                        <th class="text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($itemsDetalle as $it): ?>
                    <tr>
                        <td><?= htmlspecialchars($it["codigo"] ?? "") ?></td>
                        <td><?= htmlspecialchars($it["producto"]) ?></td>
                        <td class="text-center"><?= (int)$it["cantidad"] ?></td>
                        <td class="text-end">$<?= number_format((float)$it["precio_compra"], 2) ?></td>
                        <td class="text-end">$<?= number_format((float)$it["subtotal"], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4" class="text-end">TOTAL COMPRA:</th>
                        <th class="text-end">$<?= number_format((float)$compraDetalle["total"], 2) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div>
            <span class="badge <?= $compraDetalle["estado"] === "Anulada" ? "bg-danger" : "bg-success" ?>">
                Estado: <?= htmlspecialchars($compraDetalle["estado"]) ?>
            </span>
        </div>
    </div>
    <?php endif; ?>

    <!-- FORMULARIO NUEVA COMPRA -->
    <div class="card p-4 mb-4 no-print">
        <h5 class="mb-3">Registrar nueva compra</h5>

        <form method="POST" id="formCompra">
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label">Proveedor *</label>
                    <select name="id_proveedor" class="form-select" required>
                        <option value="">Seleccione un proveedor</option>
                        <?php foreach ($proveedores as $p): ?>
                            <option value="<?= $p["id_proveedor"] ?>">
                                <?= htmlspecialchars($p["nombre"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Empleado</label>
                    <select name="id_empleado" class="form-select">
                        <option value="">Sin asignar</option>
                        <?php foreach ($empleados as $e): ?>
                            <option value="<?= $e["id_empleado"] ?>"
                                <?= ($empleadoActual == $e["id_empleado"]) ? "selected" : "" ?>>
                                <?= htmlspecialchars($e["nombre"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">N° Documento</label>
                    <input type="text" name="numero_documento" class="form-control" maxlength="50"
                           placeholder="Ej: FAC-001">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Fecha de compra</label>
                    <input type="datetime-local" name="fecha_compra" class="form-control"
                           value="<?= date("Y-m-d\TH:i") ?>">
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="mb-0">Productos de la compra</h6>
                <button type="button" class="btn btn-outline-primary btn-sm" id="btnAgregarFila">
                    <i class="bi bi-plus-circle"></i> Agregar producto
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle" id="tablaDetalle">
                    <thead class="table-light">
                        <tr>
                            <th style="width:42%">Producto *</th>
                            <th style="width:15%">Cantidad *</th>
                            <th style="width:18%">Precio compra ($) *</th>
                            <th style="width:17%">Subtotal</th>
                            <th style="width:8%">Quitar</th>
                        </tr>
                    </thead>
                    <tbody id="detalleBody"></tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3" class="text-end">Total a pagar:</th>
                            <th colspan="2" class="fs-5 text-dark" id="totalGeneral">$0.00</th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <button type="submit" class="btn btn-merary mt-2">
                <i class="bi bi-save"></i> Registrar compra
            </button>
        </form>
    </div>

    <!-- HISTORIAL DE COMPRAS -->
    <div class="card p-4 no-print">
        <h5 class="mb-3">Compras registradas</h5>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Fecha</th>
                        <th>N° Documento</th>
                        <th>Proveedor</th>
                        <th>Empleado</th>
                        <th>Total</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($compras as $c): ?>
                    <tr>
                        <td><?= $c["id_compra"] ?></td>
                        <td><?= date("d/m/Y H:i", strtotime($c["fecha_compra"])) ?></td>
                        <td><?= htmlspecialchars($c["numero_documento"] ?? "N/A") ?></td>
                        <td><?= htmlspecialchars($c["proveedor"]) ?></td>
                        <td><?= htmlspecialchars($c["empleado"] ?? "No asignado") ?></td>
                        <td class="fw-bold">$<?= number_format((float)$c["total"], 2) ?></td>
                        <td>
                            <span class="badge <?= $c["estado"] === "Anulada" ? "bg-danger" : "bg-success" ?>">
                                <?= htmlspecialchars($c["estado"]) ?>
                            </span>
                        </td>
                        <td class="text-nowrap">
                            <a href="compras.php?ver=<?= $c["id_compra"] ?>" class="btn btn-info btn-sm text-white">
                                <i class="bi bi-eye"></i> Detalle
                            </a>
                            <?php if ($c["estado"] !== "Anulada"): ?>
                                <a href="compras.php?anular=<?= $c["id_compra"] ?>"
                                   class="btn btn-danger btn-sm"
                                   onclick="return confirm('¿Deseas anular esta compra? Se descontará del stock actual.')">
                                    <i class="bi bi-x-circle"></i> Anular
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$compras): ?>
                    <tr>
                        <td colspan="8" class="text-center">No hay compras registradas.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
const productosCatalogo = <?= json_encode($productos, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function crearOpcionesProductos() {
    let html = '<option value="">Seleccione un producto</option>';
    for (const p of productosCatalogo) {
        const cod = p.codigo ? `[${p.codigo}] ` : '';
        html += `<option value="${p.id_producto}" data-precio="${p.precio_compra}">
            ${cod}${escapeHtml(p.nombre)} (Stock: ${p.stock})
        </option>`;
    }
    return html;
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text ?? '';
    return div.innerHTML;
}

function agregarFila() {
    const tbody = document.getElementById('detalleBody');
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td>
            <select name="id_producto[]" class="form-select sel-producto" required>
                ${crearOpcionesProductos()}
            </select>
        </td>
        <td>
            <input type="number" name="cantidad[]" class="form-control inp-cantidad" min="1" value="1" required>
        </td>
        <td>
            <input type="number" name="precio_compra[]" class="form-control inp-precio" min="0" step="0.01" value="0.00" required>
        </td>
        <td class="fw-bold subtotal-celda">$0.00</td>
        <td class="text-center">
            <button type="button" class="btn btn-outline-danger btn-sm btn-quitar" title="Quitar fila">
                <i class="bi bi-trash"></i>
            </button>
        </td>
    `;

    const sel = tr.querySelector('.sel-producto');
    const inpCant = tr.querySelector('.inp-cantidad');
    const inpPrecio = tr.querySelector('.inp-precio');
    const btnQuitar = tr.querySelector('.btn-quitar');

    sel.addEventListener('change', () => {
        const opt = sel.options[sel.selectedIndex];
        const precio = opt && opt.dataset.precio ? parseFloat(opt.dataset.precio) : 0;
        inpPrecio.value = precio.toFixed(2);
        recalcularTotales();
    });

    inpCant.addEventListener('input', recalcularTotales);
    inpPrecio.addEventListener('input', recalcularTotales);

    btnQuitar.addEventListener('click', () => {
        if (tbody.querySelectorAll('tr').length > 1) {
            tr.remove();
            recalcularTotales();
        }
    });

    tbody.appendChild(tr);
    recalcularTotales();
}

function recalcularTotales() {
    let total = 0;
    document.querySelectorAll('#detalleBody tr').forEach(tr => {
        const cant = parseFloat(tr.querySelector('.inp-cantidad').value) || 0;
        const precio = parseFloat(tr.querySelector('.inp-precio').value) || 0;
        const sub = Math.max(0, cant * precio);
        tr.querySelector('.subtotal-celda').textContent = '$' + sub.toFixed(2);
        total += sub;
    });
    document.getElementById('totalGeneral').textContent = '$' + total.toFixed(2);
}

document.getElementById('btnAgregarFila').addEventListener('click', agregarFila);
agregarFila();
</script>
</body>
</html>
