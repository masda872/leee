<?php
ini_set('display_errors','0');
ini_set('log_errors','1');
$requestId = bin2hex(random_bytes(8));
header('X-Request-ID: '.$requestId);
function logTechnicalError(Throwable $error, string $operation): void {
    global $requestId;
    $operation = preg_replace('/[^a-zA-Z0-9_\/. -]/','_',substr($operation,0,80));
    error_log(sprintf('%s request=%s operation=%s error=%s code=%s',gmdate('c'),$requestId,$operation,get_class($error),$error->getCode()));
}
set_exception_handler(static function(Throwable $error): void {
    logTechnicalError($error,basename($_SERVER['SCRIPT_NAME']??'unknown'));
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Не удалось обработать запрос. Попробуйте позже.';
});
$db = new PDO(...require __DIR__.'/config.php');
