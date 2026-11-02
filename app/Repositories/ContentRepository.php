<?php

namespace App\Repositories;

use App\Models\Content;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ContentRepository
{
    public function create(int $tenantId, array $data): Content
    {
        return Content::create(array_merge($data, ['tenant_id' => $tenantId]));
    }

    public function findById(int $id): ?Content
    {
        return Content::find($id);
    }

    public function update(Content $content, array $data): bool
    {
        return $content->update($data);
    }

    public function delete(Content $content): bool
    {
        return $content->delete();
    }

    public function paginateByTenant(int $tenantId, int $perPage = 15): LengthAwarePaginator
    {
        return Content::where('tenant_id', $tenantId)->latest()->paginate($perPage);
    }

    public function findByType(int $tenantId, string $type): LengthAwarePaginator
    {
        return Content::where('tenant_id', $tenantId)
            ->where('type', $type)
            ->latest()
            ->paginate(15);
    }
}
