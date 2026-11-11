# User Guide

## Sign in
Use the Super Admin account created with the CLI script.

## Add a branch
Insert branches through a controlled admin workflow or SQL initially. Branch code must be unique (e.g. DHK, NYC, MNL). Example:
```sql
INSERT INTO branches(code,name,country,city) VALUES
('DHK','Dhaka Office','Bangladesh','Dhaka'),
('NYC','New York Office','USA','New York'),
('MNL','Manila Office','Philippines','Manila');
```

## Add employees and departments
```sql
INSERT INTO departments(name) VALUES ('IT'),('Operations'),('HR');
INSERT INTO employees(employee_code,name,email,department_id,branch_id,job_title)
VALUES ('EMP-001','Example Employee','employee@example.com',1,1,'Support Analyst');
```

## Register assets
Open Assets → Register. Choose the branch and category. The system assigns the next ID automatically. The ID cannot be selected manually.

## Print QR label
Open the asset detail page and choose Print label. Scan the QR with a phone camera; sign in to view the record.

## Assign and return
Open Assignments, choose an available asset and active employee. To return it, use the Return action and record condition.

## Inventory verification
Open Inventory, create a session for a branch, then record each asset as verified, missing, damaged, or mismatched.

## Export
Open Reports. Export CSV for data analysis or PDF for a shareable snapshot.
