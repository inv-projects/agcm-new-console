<?php
echo "Hello from Agent script!\n";
echo "Current User: {$current_user}\n";
echo "Args: {$safe_args}\n";
if ($con && $con->ping()) echo "DB: OK\n"; else echo "DB: Not connected.\n";
