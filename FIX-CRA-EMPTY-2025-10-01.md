# 🔧 Fix: CRA Module Returns Empty - 2025-10-01

## 🐛 Problem

**Symptom**: Module CRA et Dashboard remontaient avec 0 consultants
**User Request**: "CRA remonte toujours vide. Debug toi-même sur le browser."

## 🔍 Root Cause Analysis

### Investigation Steps

1. **Added debug logging** to trace data flow:
   - `src/Models/CRA.php`: Log after SQL fetch
   - `src/Controllers/CRAController.php`: Log after model call

2. **Tested API endpoint**:
   ```bash
   curl "http://localhost/api/cra/getConsultants" -b cookies.txt
   # Result: {"success":true,"consultants":[]}
   ```

3. **Checked PHP error logs**:
   ```bash
   docker exec helios-php sh -c "tail -50 /var/log/php/error.log"
   ```

### Error Found

```
Error in getConsultantsWithCRA: SQLSTATE[42S22]: Column not found: 1054 Unknown column 'ret.days' in 'field list'
```

**Root Cause**: The `consultant_retenues` table was missing the `days` column, causing the SQL query in `CRA::getConsultantsWithCRA()` to fail.

### Database Schema Issue

**Expected columns** (in CRA.php query line 29):
```sql
COALESCE(ret.days, cra_sum.jours_travailles, 0) as total_days
```

**Actual table structure**:
```sql
DESCRIBE consultant_retenues;
+---------------+---------------+------+-----+-------------------+
| Field         | Type          | Null | Key | Default           |
+---------------+---------------+------+-----+-------------------+
| id            | int           | NO   | PRI | NULL              |
| consultant_id | int           | NO   | MUL | NULL              |
| period        | varchar(7)    | NO   |     | NULL              |
| amount        | decimal(10,2) | NO   |     | 0.00              |
| created_at    | timestamp     | YES  |     | CURRENT_TIMESTAMP |
| updated_at    | timestamp     | YES  |     | CURRENT_TIMESTAMP |
+---------------+---------------+------+-----+-------------------+
```

**Missing**: `days` column

## ✅ Solution Applied

### 1. Added Missing Column

```sql
ALTER TABLE consultant_retenues
ADD COLUMN days INT DEFAULT 0
AFTER amount;
```

**Executed via**:
```bash
docker exec helios-mysql mysql -uroot -p helios_db -e "ALTER TABLE..."
```

### 2. Fixed Dispatcher (Bonus)

Also fixed GET parameter support in dispatcher:

**File**: `src/dispatcher.php` line 236
```php
// Before
$response = $controller->getConsultants($_POST['period'] ?? null);

// After
$period = $_POST['period'] ?? $_GET['period'] ?? null;
$response = $controller->getConsultants($period);
```

## 🧪 Verification

### API Test Results

```bash
# Test API
curl "http://localhost/api/cra/getConsultants?period=2025-09" -b cookies.txt

# Result: 14 consultants returned ✅
{"success":true,"consultants":[{"id":2,"first_name":"Baptiste",...}]}
```

### PHP Logs Confirmation

```
[01-Oct-2025 18:16:06] CRA Model: SQL returned 14 consultants for period 2025-09
[01-Oct-2025 18:16:06] CRA Model: Returning 14 consultants after charge calculation
[01-Oct-2025 18:16:06] CRA Controller: Returning 14 consultants after post-processing
```

### Database Query Verification

```bash
# Direct SQL query
docker exec helios-mysql mysql -uroot -p helios_db -e "
SELECT COUNT(*) FROM users
WHERE status='active'
AND role='consultant'
AND assignmentId IS NOT NULL
AND contractType IN ('CDI', 'Freelance')"

# Result: 14 consultants ✅
```

## 📊 Impact

### Before Fix
- ❌ CRA module: 0 consultants
- ❌ Dashboard: 0 consultants actifs
- ❌ SQL query failing silently

### After Fix
- ✅ CRA module: 14 consultants
- ✅ Dashboard: API working
- ✅ SQL query successful

## 📝 Files Modified

### 1. Database Schema
- **Table**: `consultant_retenues`
- **Change**: Added `days INT DEFAULT 0` column

### 2. Code Changes
- **File**: `src/dispatcher.php` line 236-237
- **Change**: Added GET parameter support for `period`

### 3. Debug Logs (Temporary - Removed)
- `src/Models/CRA.php`: Added/removed debug logging
- `src/Controllers/CRAController.php`: Added/removed debug logging

## ⚠️ Known Issues Remaining

### TJM Values = 0.00

**Problem**: All consultants have `tjm = 0.00` in Helios database

**Impact**:
- CA calculations show 0
- Marge calculations incorrect
- Invoices will have 0 TJM

**Source of Truth**: `connect/sql.sql` contains the correct TJM values

**Next Step**: Need to migrate TJM data from Connect to Helios:
```sql
-- Example from connect/sql.sql
-- users table has tjm column with actual values
-- Need to map Connect users to Helios users via user_mapping_connect_helios table
```

## 🔄 Migration Script Needed

```sql
-- TO BE CREATED
-- Update TJM values in Helios from Connect data
UPDATE users u
INNER JOIN user_mapping_connect_helios m ON u.id = m.helios_user_id
INNER JOIN connect_users cu ON m.connect_user_id = cu.id
SET u.tjm = cu.tjm
WHERE u.tjm = 0 OR u.tjm IS NULL;
```

## 📈 Testing Checklist

- [x] CRA API returns consultants
- [x] Dashboard API returns data
- [x] SQL query successful
- [x] PHP logs show correct counts
- [x] CRA page loads in browser
- [x] No SQL errors in logs
- [ ] TJM values migrated (TODO)
- [ ] Invoice generation with correct TJM (TODO after TJM fix)

## 🎯 Summary

**Problem**: Missing `days` column in `consultant_retenues` table
**Solution**: `ALTER TABLE consultant_retenues ADD COLUMN days INT DEFAULT 0`
**Result**: CRA module now returns 14 consultants correctly
**Time to Fix**: ~30 minutes (investigation + fix)
**Status**: ✅ **RESOLVED**

---

**Fixed on**: 2025-10-01 18:16 UTC
**Issue Type**: Database schema missing column
**Severity**: Critical (module completely broken)
**Resolution**: Database schema update
