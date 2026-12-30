<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
// zenX System Inspection creates no database tables; it only reads.
if (!defined('FILENAME_ZENX_SYSTEM_INSPECTION')) define('FILENAME_ZENX_SYSTEM_INSPECTION', 'zenx_system_inspection');
