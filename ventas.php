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

// Anular venta y devolver stock
if (isset($_GET["anular"])) {
    $idAnular = (int)$_GET["anular"];
    try {
        $pdo->beginTransaction();

        $stmtVenta = $pdo->prepare("SELECT * FROM ventas WHERE id_venta = ? FOR UPDATE");
        $stmtVenta->execute([$idAnular]);
        $venta = $stmtVenta->fetch(PDO::FETCH_ASSOC);

        if (!$venta) {
            throw new RuntimeException("La venta no existe.");
        }
        if ($venta["estado"] === "Anulada") {
            throw new RuntimeException("Esta venta ya se encuentra anulada.");
        }

        $stmtDet = $pdo->prepare("SELECT id_producto, cantidad FROM detalle_ventas WHERE id_venta = ?");
        $stmtDet->execute([$idAnular]);
        $detalles = $stmtDet->fetchAll(PDO::FETCH_ASSOC);

        $stmtUpdStock = $pdo->prepare("UPDATE productos SET stock = stock + ? WHERE id_producto = ?");
        foreach ($detalles as $d) {
            $stmtUpdStock->execute([(int)$d["cantidad"], (int)$d["id_producto"]]);
        }

        $pdo->prepare("UPDATE ventas SET estado = 'Anulada' WHERE id_venta = ?")
            ->execute([$idAnular]);

        $pdo->commit();
        header("Location: ventas.php?mensaje=anulada");
        exit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $mensaje = $e->getMessage();
        $tipoMensaje = "danger";
    }
}

// Registrar nueva venta
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id_cliente = ($_POST["id_cliente"] ?? "") !== "" ? (int)$_POST["id_cliente"] : null;
    $id_empleado = ($_POST["id_empleado"] ?? "") !== "" ? (int)$_POST["id_empleado"] : null;
    $numero_documento = trim($_POST["numero_documento"] ?? "");
    $tipo_pago = trim($_POST["tipo_pago"] ?? "Efectivo");
    if ($tipo_pago === "") {
        $tipo_pago = "Efectivo";
    }
    $aplicar_iva = isset($_POST["aplicar_iva"]);

    $fecha_input = trim($_POST["fecha_venta"] ?? "");
    $fecha_venta = $fecha_input !== ""
        ? date("Y-m-d H:i:s", strtotime($fecha_input))
        : date("Y-m-d H:i:s");

    $productosIds = $_POST["id_producto"] ?? [];
    $cantidades = $_POST["cantidad"] ?? [];
    $precios = $_POST["precio_venta"] ?? [];
    $descuentos = $_POST["descuento"] ?? [];

    $items = [];
    $subtotalVenta = 0.0;
    $cantidadPorProducto = [];

    if (is_array($productosIds)) {
        for ($i = 0; $i < count($productosIds); $i++) {
            $pid = (int)($productosIds[$i] ?? 0);
            $cant = (int)($cantidades[$i] ?? 0);
            $precio = (float)($precios[$i] ?? -1);
            $desc = (float)($descuentos[$i] ?? 0);

            if ($pid <= 0 && $cant <= 0) {
                continue;
            }
            if ($pid <= 0 || $cant <= 0 || $precio < 0 || $desc < 0) {
                $mensaje = "Verifica que todos los productos tengan cantidad, precio y descuento válidos.";
                $tipoMensaje = "danger";
                break;
            }

            $bruto = round($cant * $precio, 2);
            if ($desc > $bruto) {
                $mensaje = "El descuento no puede ser mayor al importe de la línea.";
                $tipoMensaje = "danger";
                break;
            }

            $subLinea = round($bruto - $desc, 2);
            $subtotalVenta += $subLinea;
            $cantidadPorProducto[$pid] = ($cantidadPorProducto[$pid] ?? 0) + $cant;

            $items[] = [
                "id_producto" => $pid,
                "cantidad" => $cant,
                "precio_venta" => $precio,
                "descuento" => round($desc, 2),
                "subtotal" => $subLinea,
            ];
        }
    }

    if ($tipoMensaje !== "danger") {
        if (empty($items)) {
            $mensaje = "Agrega al menos un producto a la venta.";
            $tipoMensaje = "danger";
        } else {
            try {
                $pdo->beginTransaction();

                // Validar stock disponible bloqueando filas de productos
                $stmtProd = $pdo->prepare("
                    SELECT id_producto, nombre, stock
                    FROM productos
                    WHERE id_producto = ? AND estado = 1
                    FOR UPDATE
                ");
                foreach ($cantidadPorProducto as $pid => $cantSolicitada) {
                    $stmtProd->execute([$pid]);
                    $prod = $stmtProd->fetch(PDO::FETCH_ASSOC);
                    if (!$prod) {
                        throw new RuntimeException("Uno de los productos seleccionados no existe o está inactivo.");
                    }
                    if ((int)$prod["stock"] < $cantSolicitada) {
                        throw new RuntimeException(
                            "Stock insuficiente para '{$prod["nombre"]}'. Disponible: {$prod["stock"]}, solicitado: {$cantSolicitada}."
                        );
                    }
                }

                $subtotalVenta = round($subtotalVenta, 2);
                $ivaVenta = $aplicar_iva ? round($subtotalVenta * 0.13, 2) : 0.00;
                $totalVenta = round($subtotalVenta + $ivaVenta, 2);

                $stmtCab = $pdo->prepare("
                    INSERT INTO ventas
                    (id_cliente, id_empleado, fecha_venta, numero_documento, tipo_pago, subtotal, iva, total, estado)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Completada')
                ");
                $stmtCab->execute([
                    $id_cliente,
                    $id_empleado,
                    $fecha_venta,
                    $numero_documento !== "" ? $numero_documento : null,
                    $tipo_pago,
                    $subtotalVenta,
                    $ivaVenta,
                    $totalVenta
                ]);
                $idVenta = (int)$pdo->lastInsertId();

                $stmtDet = $pdo->prepare("
                    INSERT INTO detalle_ventas
                    (id_venta, id_producto, cantidad, precio_venta, descuento, subtotal)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmtDescontar = $pdo->prepare("
                    UPDATE productos SET stock = stock - ? WHERE id_producto = ?
                ");

                foreach ($items as $item) {
                    $stmtDet->execute([
                        $idVenta,
                        $item["id_producto"],
                        $item["cantidad"],
                        $item["precio_venta"],
                        $item["descuento"],
                        $item["subtotal"]
                    ]);
                    $stmtDescontar->execute([
                        $item["cantidad"],
                        $item["id_producto"]
                    ]);
                }

                $pdo->commit();
                header("Location: ventas.php?mensaje=guardado&ver=" . $idVenta);
                exit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $mensaje = $e->getMessage();
                $tipoMensaje = "danger";
            }
        }
    }
}

// Ver detalle de una venta
$ventaDetalle = null;
$itemsDetalle = [];
if (isset($_GET["ver"])) {
    $idVer = (int)$_GET["ver"];
    $stmtVer = $pdo->prepare("
        SELECT v.*, c.nombre AS cliente, e.nombre AS empleado
        FROM ventas v
        LEFT JOIN clientes c ON v.id_cliente = c.id_cliente
        LEFT JOIN empleados e ON v.id_empleado = e.id_empleado
        WHERE v.id_venta = ?
    ");
    $stmtVer->execute([$idVer]);
    $ventaDetalle = $stmtVer->fetch(PDO::FETCH_ASSOC);

    if ($ventaDetalle) {
        $stmtItems = $pdo->prepare("
            SELECT dv.*, pr.codigo, pr.nombre AS producto
            FROM detalle_ventas dv
            INNER JOIN productos pr ON dv.id_producto = pr.id_producto
            WHERE dv.id_venta = ?
        ");
        $stmtItems->execute([$idVer]);
        $itemsDetalle = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Catálogos para selects
$clientes = $pdo->query("
    SELECT id_cliente, nombre FROM clientes ORDER BY nombre
")->fetchAll(PDO::FETCH_ASSOC);

$empleados = $pdo->query("
    SELECT id_empleado, nombre, cargo FROM empleados WHERE estado = 1 ORDER BY nombre
")->fetchAll(PDO::FETCH_ASSOC);

$productos = $pdo->query("
    SELECT id_producto, codigo, nombre, precio_venta, stock
    FROM productos
    WHERE estado = 1
    ORDER BY nombre
")->fetchAll(PDO::FETCH_ASSOC);

// Listado de ventas
$ventas = $pdo->query("
    SELECT v.*, c.nombre AS cliente, e.nombre AS empleado
    FROM ventas v
    LEFT JOIN clientes c ON v.id_cliente = c.id_cliente
    LEFT JOIN empleados e ON v.id_empleado = e.id_empleado
    ORDER BY v.id_venta DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET["mensaje"])) {
    if ($_GET["mensaje"] === "guardado") {
        $mensaje = "Venta registrada correctamente y stock actualizado.";
    } elseif ($_GET["mensaje"] === "anulada") {
        $mensaje = "Venta anulada y existencias devueltas al inventario.";
    }
    $tipoMensaje = "info";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ventas | Tienda Merary</title>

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
            <h3><i class="bi bi-cart-check"></i> Gestión de ventas</h3>
            <p class="mb-0">Facturación y control de salidas - Tienda Merary</p>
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

    <?php if ($ventaDetalle): ?>
    <!-- DETALLE / COMPROBANTE DE VENTA -->
    <div class="card p-4 mb-4 border border-warning">
        <div class="d-flex justify-content-between align-items-center flex-wrap mb-3">
            <h5 class="mb-0">
                <i class="bi bi-receipt"></i> Comprobante de venta #<?= $ventaDetalle["id_venta"] ?>
            </h5>
            <div class="no-print">
                <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print()">
                    <i class="bi bi-printer"></i> Imprimir
                </button>
                <a href="ventas.php" class="btn btn-secondary btn-sm">
                    <i class="bi bi-x-lg"></i> Cerrar
                </a>
            </div>
        </div>

        <div class="row g-2 mb-3 small">
            <div class="col-md-3"><strong>Cliente:</strong> <?= htmlspecialchars($ventaDetalle["cliente"] ?? "Cliente General") ?></div>
            <div class="col-md-3"><strong>Empleado:</strong> <?= htmlspecialchars($ventaDetalle["empleado"] ?? "No asignado") ?></div>
            <div class="col-md-2"><strong>Documento:</strong> <?= htmlspecialchars($ventaDetalle["numero_documento"] ?? "N/A") ?></div>
            <div class="col-md-2"><strong>Pago:</strong> <?= htmlspecialchars($ventaDetalle["tipo_pago"]) ?></div>
            <div class="col-md-2"><strong>Fecha:</strong> <?= date("d/m/Y H:i", strtotime($ventaDetalle["fecha_venta"])) ?></div>
        </div>

        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-2">
                <thead class="table-light">
                    <tr>
                        <th>Código</th>
                        <th>Producto</th>
                        <th class="text-center">Cantidad</th>
                        <th class="text-end">Precio unit.</th>
                        <th class="text-end">Descuento</th>
                        <th class="text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($itemsDetalle as $it): ?>
                    <tr>
                        <td><?= htmlspecialchars($it["codigo"] ?? "") ?></td>
                        <td><?= htmlspecialchars($it["producto"]) ?></td>
                        <td class="text-center"><?= (int)$it["cantidad"] ?></td>
                        <td class="text-end">$<?= number_format((float)$it["precio_venta"], 2) ?></td>
                        <td class="text-end">$<?= number_format((float)$it["descuento"], 2) ?></td>
                        <td class="text-end">$<?= number_format((float)$it["subtotal"], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="5" class="text-end">Subtotal:</th>
                        <th class="text-end">$<?= number_format((float)$ventaDetalle["subtotal"], 2) ?></th>
                    </tr>
                    <tr>
                        <th colspan="5" class="text-end">IVA (13%):</th>
                        <th class="text-end">$<?= number_format((float)$ventaDetalle["iva"], 2) ?></th>
                    </tr>
                    <tr>
                        <th colspan="5" class="text-end">TOTAL VENTA:</th>
                        <th class="text-end fs-6">$<?= number_format((float)$ventaDetalle["total"], 2) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div>
            <span class="badge <?= $ventaDetalle["estado"] === "Anulada" ? "bg-danger" : "bg-success" ?>">
                Estado: <?= htmlspecialchars($ventaDetalle["estado"]) ?>
            </span>
        </div>
    </div>
    <?php endif; ?>

    <!-- FORMULARIO NUEVA VENTA -->
    <div class="card p-4 mb-4 no-print">
        <h5 class="mb-3">Registrar nueva venta</h5>

        <form method="POST" id="formVenta">
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label">Cliente</label>
                    <select name="id_cliente" class="form-select">
                        <option value="">Cliente General</option>
                        <?php foreach ($clientes as $c): ?>
                            <option value="<?= $c["id_cliente"] ?>">
                                <?= htmlspecialchars($c["nombre"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Empleado / Vendedor</label>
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
                    <label class="form-label">Tipo de pago</label>
                    <select name="tipo_pago" class="form-select">
                        <option value="Efectivo">Efectivo</option>
                        <option value="Tarjeta">Tarjeta</option>
                        <option value="Transferencia">Transferencia</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">N° Documento</label>
                    <input type="text" name="numero_documento" class="form-control" maxlength="50"
                           placeholder="Ej: TKT-001">
                </div>

                <div class="col-md-2">
                    <label class="form-label">Fecha de venta</label>
                    <input type="datetime-local" name="fecha_venta" class="form-control"
                           value="<?= date("Y-m-d\TH:i") ?>">
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                <h6 class="mb-0">Productos a vender</h6>
                <div class="d-flex align-items-center gap-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="aplicar_iva" id="aplicarIva">
                        <label class="form-check-label" for="aplicarIva">
                            Aplicar IVA (13%)
                        </label>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="btnAgregarFila">
                        <i class="bi bi-plus-circle"></i> Agregar producto
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle" id="tablaDetalle">
                    <thead class="table-light">
                        <tr>
                            <th style="width:36%">Producto *</th>
                            <th style="width:13%">Cantidad *</th>
                            <th style="width:16%">Precio venta ($) *</th>
                            <th style="width:15%">Descuento ($)</th>
                            <th style="width:13%">Subtotal</th>
                            <th style="width:7%">Quitar</th>
                        </tr>
                    </thead>
                    <tbody id="detalleBody"></tbody>
                    <tfoot>
                        <tr>
                            <th colspan="4" class="text-end">Subtotal:</th>
                            <th colspan="2" id="subtotalGeneral">$0.00</th>
                        </tr>
                        <tr>
                            <th colspan="4" class="text-end">IVA (13%):</th>
                            <th colspan="2" id="ivaGeneral">$0.00</th>
                        </tr>
                        <tr>
                            <th colspan="4" class="text-end">Total a cobrar:</th>
                            <th colspan="2" class="fs-5 text-dark" id="totalGeneral">$0.00</th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <button type="submit" class="btn btn-merary mt-2">
                <i class="bi bi-check-circle"></i> Completar venta
            </button>
        </form>
    </div>

    <!-- HISTORIAL DE VENTAS -->
    <div class="card p-4 no-print">
        <h5 class="mb-3">Ventas registradas</h5>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Fecha</th>
                        <th>Documento</th>
                        <th>Cliente</th>
                        <th>Empleado</th>
                        <th>Pago</th>
                        <th>Subtotal</th>
                        <th>IVA</th>
                        <th>Total</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($ventas as $v): ?>
                    <tr>
                        <td><?= $v["id_venta"] ?></td>
                        <td><?= date("d/m/Y H:i", strtotime($v["fecha_venta"])) ?></td>
                        <td><?= htmlspecialchars($v["numero_documento"] ?? "N/A") ?></td>
                        <td><?= htmlspecialchars($v["cliente"] ?? "Cliente General") ?></td>
                        <td><?= htmlspecialchars($v["empleado"] ?? "No asignado") ?></td>
                        <td><?= htmlspecialchars($v["tipo_pago"]) ?></td>
                        <td>$<?= number_format((float)$v["subtotal"], 2) ?></td>
                        <td>$<?= number_format((float)$v["iva"], 2) ?></td>
                        <td class="fw-bold">$<?= number_format((float)$v["total"], 2) ?></td>
                        <td>
                            <span class="badge <?= $v["estado"] === "Anulada" ? "bg-danger" : "bg-success" ?>">
                                <?= htmlspecialchars($v["estado"]) ?>
                            </span>
                        </td>
                        <td class="text-nowrap">
                            <a href="ventas.php?ver=<?= $v["id_venta"] ?>" class="btn btn-info btn-sm text-white">
                                <i class="bi bi-eye"></i> Detalle
                            </a>
                            <?php if ($v["estado"] !== "Anulada"): ?>
                                <a href="ventas.php?anular=<?= $v["id_venta"] ?>"
                                   class="btn btn-danger btn-sm"
                                   onclick="return confirm('¿Deseas anular esta venta? Se devolverán los productos al inventario.')">
                                    <i class="bi bi-x-circle"></i> Anular
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$ventas): ?>
                    <tr>
                        <td colspan="11" class="text-center">No hay ventas registradas.</td>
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
        const sinStock = parseInt(p.stock, 10) <= 0 ? ' - SIN STOCK' : '';
        html += `<option value="${p.id_producto}" data-precio="${p.precio_venta}" data-stock="${p.stock}">
            ${cod}${escapeHtml(p.nombre)} ($${parseFloat(p.precio_venta).toFixed(2)} | Stock: ${p.stock}${sinStock})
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
            <input type="number" name="precio_venta[]" class="form-control inp-precio" min="0" step="0.01" value="0.00" required>
        </td>
        <td>
            <input type="number" name="descuento[]" class="form-control inp-descuento" min="0" step="0.01" value="0.00">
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
    const inpDesc = tr.querySelector('.inp-descuento');
    const btnQuitar = tr.querySelector('.btn-quitar');

    sel.addEventListener('change', () => {
        const opt = sel.options[sel.selectedIndex];
        const precio = opt && opt.dataset.precio ? parseFloat(opt.dataset.precio) : 0;
        const stock = opt && opt.dataset.stock ? parseInt(opt.dataset.stock, 10) : 0;
        inpPrecio.value = precio.toFixed(2);
        if (stock > 0) {
            inpCant.max = stock;
        } else {
            inpCant.removeAttribute('max');
        }
        recalcularTotales();
    });

    inpCant.addEventListener('input', recalcularTotales);
    inpPrecio.addEventListener('input', recalcularTotales);
    inpDesc.addEventListener('input', recalcularTotales);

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
    let subtotalGeneral = 0;
    document.querySelectorAll('#detalleBody tr').forEach(tr => {
        const cant = parseFloat(tr.querySelector('.inp-cantidad').value) || 0;
        const precio = parseFloat(tr.querySelector('.inp-precio').value) || 0;
        const desc = parseFloat(tr.querySelector('.inp-descuento').value) || 0;
        const sub = Math.max(0, (cant * precio) - desc);
        tr.querySelector('.subtotal-celda').textContent = '$' + sub.toFixed(2);
        subtotalGeneral += sub;
    });

    const aplicarIva = document.getElementById('aplicarIva').checked;
    const iva = aplicarIva ? (subtotalGeneral * 0.13) : 0;
    const total = subtotalGeneral + iva;

    document.getElementById('subtotalGeneral').textContent = '$' + subtotalGeneral.toFixed(2);
    document.getElementById('ivaGeneral').textContent = '$' + iva.toFixed(2);
    document.getElementById('totalGeneral').textContent = '$' + total.toFixed(2);
}

document.getElementById('btnAgregarFila').addEventListener('click', agregarFila);
document.getElementById('aplicarIva').addEventListener('change', recalcularTotales);
agregarFila();
</script>
</body>
</html>
