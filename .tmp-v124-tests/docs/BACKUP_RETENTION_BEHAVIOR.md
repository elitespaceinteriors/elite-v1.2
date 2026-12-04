# Backup retention behavior

Retention is counted in **backup executions (sets)** for each scheduled type. Each set contains `database-backup.zip`, `full-directory-backup.zip`, and `combined-backup.zip`. Daily, weekly, and monthly retention counts are independent. Manual runs are excluded from automated retention.

- When strict enforcement is off, retention is pruned only after an execution has uploaded all three archives successfully to every enabled destination. Failed and partial executions are preserved for diagnosis and recovery; successful sets are reduced to the configured maximum for that schedule.
- When strict enforcement is on, pruning runs after successful and unsuccessful executions. The newest configured number of sets for that schedule are kept, regardless of their status. This can remove the only remaining successful set after a series of failures; enable only if storage limits require that behavior.
- Remote folder deletion is isolated per destination. A destination failure does not stop cleanup at other destinations. Failed cleanup is retained in run state and notified when mail is available; the corresponding run record and local files remain for retry/inspection.
- An execution date has a schedule subfolder and unique run identifier under each destination's configured prefix. This prevents daily, weekly, monthly, and manual runs on the same date from overwriting each other.
- Limits from 1 through 9999 are accepted. A newly completed set counts toward that schedule's maximum.

The scheduler runs daily/weekly/monthly jobs in that order. When daily and monthly schedules coincide, daily runs first and monthly runs afterward. Weekly execution is once on its selected weekday.
