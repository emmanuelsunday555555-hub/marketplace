<?php
// SECRET values. This file must stay private (it lives in the protected app/ folder).
// NEVER change PIN_PEPPER after customers have created PINs: every PIN would stop working.

if (!defined('BASE_PATH')) {
    http_response_code(403);
    exit('Forbidden');
}

define('PIN_PEPPER', '955e37dd02459c177b7ef84afd20f9a7d7360553b4162d73ed182948d3f63e99');


