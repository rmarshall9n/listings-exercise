<?php

namespace App\Http\Controllers;

use App\Http\Resources\AlertResource;
use App\Queries\SavedSearchAlertQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AlertController extends Controller
{
    public function __construct(private readonly SavedSearchAlertQuery $alerts) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $perPage = max(1, min(100, $request->integer('per_page', 15)));

        $alerts = $this->alerts->paginateForUser($user, $perPage);

        return Inertia::render('Alerts/Index', [
            'alerts' => AlertResource::collection($alerts),
        ]);
    }
}
