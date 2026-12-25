<?php
declare(strict_types=1);
/** Request additional read scopes only after the operator has confirmed the corresponding app permissions.
 * Existing publication-only connections and default OAuth flows remain unchanged. */
function metrics_oauth_enabled(array $c,string $network):bool {
 return !empty($c['allow_metrics'])&&in_array($network,(array)($c['metrics_oauth_networks']??[]),true);
}
