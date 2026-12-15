# Database structure

Export your HRMS database **structure only** from phpMyAdmin and save it here as `schema.sql`:

1. phpMyAdmin → select the HRMS database → **Export**
2. Export method: **Custom**
3. Format-specific options: choose **structure** (not "structure and data")
4. Click **Go** and save the file as `db/schema.sql`

Structure only keeps real employee data out of the AI tool. If the agent needs example rows to understand something (e.g. status values), add a few **fake** rows to a separate file `db/sample-data.sql`.
