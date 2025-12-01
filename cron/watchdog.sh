#!/bin/bash

# This script continuously launches the process_queue.php worker.
# It ensures that a new worker is started as soon as the previous one finishes.

LOG_FILE="$(dirname "$0")"/../logs/watchdog.log
WORKER_SCRIPT="$(dirname "$0")"/process_queue.php

# Ensure the log directory exists
mkdir -p "$(dirname "$LOG_FILE")"

echo "$(date)" "Watchdog started. Logging to $LOG_FILE" >> "$LOG_FILE"

while true
do
    echo "$(date)" "Launching worker: $WORKER_SCRIPT" >> "$LOG_FILE"
    php "$WORKER_SCRIPT" >> "$LOG_FILE" 2>&1
    WORKER_EXIT_CODE=$?
    echo "$(date)" "Worker finished with exit code $WORKER_EXIT_CODE" >> "$LOG_FILE"

    # Add a small delay to prevent 100% CPU usage if there are no jobs
    # and to allow for graceful shutdown if needed.
    sleep 1
done
