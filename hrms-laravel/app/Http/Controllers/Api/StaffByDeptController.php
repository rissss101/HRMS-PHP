<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdminContext;
use App\Services\PerformanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: hrms-java/.../controller/api/StaffByDeptController.java (/api/staffByDept, /api/admin/staffByDept).
 * JSON keys are the Java ones (id, name, departmentId, department). It serves the performance page, so it has the same access and scope (P10).
 */
class StaffByDeptController extends Controller
{
    public function index(Request $request, PerformanceService $performance, AdminContext $admins): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store'];
        $scope = $performance->scopeFor($admins->current(), auth('web')->user());
        if ($scope === false) {
            return response()->json(['error' => 'Access denied.'], 403, $headers);
        }
        $input = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;

        try {
            if (strcasecmp((string) $input('action'), 'departments') === 0) {
                $rows = DB::select('SELECT id, name FROM departments ORDER BY name ASC');

                return response()->json(array_map(fn ($d) => [
                    'id' => (int) $d->id, 'name' => $d->name ?? 'Department '.$d->id,
                ], $rows), 200, $headers);
            }

            $param = null;
            foreach (['departmentId', 'deptId', 'dept'] as $name) {
                $value = $input($name);
                if ($value !== null && trim($value) !== '') {
                    $param = $value;
                    break;
                }
            }

            return response()->json($this->staff($param, $scope), 200, $headers);
        } catch (Throwable) {
            return response()->json(['error' => 'Could not load the list.'], 500, $headers);
        }
    }

    /** @return array<int, array{id: int, name: string, departmentId: int, department: string}> */
    private function staff(?string $param, ?int $managerId): array
    {
        $isAll = $param === null || strtoupper(trim($param)) === 'ALL' || trim($param) === '0';
        $sql = "SELECT u.id, u.full_name, COALESCE(u.department_id, 0) AS dept_id, COALESCE(d.name, '-') AS dept_name
                FROM users u LEFT JOIN departments d ON d.id = u.department_id
                WHERE u.account_status IN ('ENABLED', 'ACTIVE') ";
        $bindings = [];
        if ($managerId !== null) {
            $sql .= ' AND u.manager_id = ? ';
            $bindings[] = $managerId;
        }

        if (! $isAll) {
            $clean = trim($param);
            if (preg_match('/^[+-]?\d+$/D', $clean) === 1) {
                $sql .= ' AND (u.department_id = ? OR d.id = ?) ';
                array_push($bindings, (int) $clean, (int) $clean);
            } elseif (in_array(strtolower($clean), ['it', 'it department'], true)) {
                $sql .= " AND (d.name LIKE '%Tech%' OR d.name LIKE '%IT%') ";
            } else {
                $sql .= ' AND d.name LIKE ? ';
                $bindings[] = '%'.$clean.'%';
            }
        }

        return array_map(fn ($r) => [
            'id' => (int) $r->id,
            'name' => $r->full_name ?? 'Staff '.$r->id,
            'departmentId' => (int) $r->dept_id,
            'department' => $r->dept_name ?? '-',
        ], DB::select($sql.' ORDER BY u.full_name ASC', $bindings));
    }
}
