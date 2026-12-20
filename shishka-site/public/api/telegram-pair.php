<?php
// Enrollment has been completed. Do not retain a credential entry page.
http_response_code(404);
exit;
