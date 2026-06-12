<?php

return [
    // When set, /metrics requires ?token=<this> (or Bearer). Empty = open (dev).
    // Production should set METRICS_TOKEN and/or restrict the route at the network.
    'token' => env('METRICS_TOKEN'),
];
