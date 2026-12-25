<?php
require_once __DIR__.'/../src/AgencyRoles.php';
if(!agency_internal_tools_allowed(['agency_overview','agency_team','delegate'])||agency_internal_tools_allowed(['agency_overview','web_search'])||agency_internal_tools_allowed(['delegate_team']))throw new RuntimeException('Internal tool isolation');
echo "Internal agency tool isolation OK\n";
