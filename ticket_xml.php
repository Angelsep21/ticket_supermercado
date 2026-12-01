<?php
// Descarga la cadena XML sellada del ticket
require_once 'model/acceso_ticket.php';

if (!$venta || empty($venta->xml)) {
    http_response_code(404);
    exit('No existe el ticket solicitado.');
}
header('Content-Type: application/xml; charset=utf-8');
header('Content-Disposition: ' . (isset($_GET['ver']) ? 'inline' : 'attachment') . '; filename="ticket_' . folio($venta->id) . '.xml"');
header('X-Content-Type-Options: nosniff');
echo $venta->xml;
