<?php

namespace App\Http\Controllers;

use App\Models\Vacancy;
use App\Services\SemanticSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VacancyController extends Controller
{

    public function __construct(private readonly SemanticSearchService $searchService)
    {
    }

    public function index(): JsonResponse
    {
        $vacancies = Vacancy::get();
        return response()->json($vacancies);
    }

    public function store(Request $request): JsonResponse
    {
        $validatedData = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
        ]);

        $vacancy = Vacancy::create($validatedData);

        return response()->json($vacancy, 201);
    }


    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'query' => 'required|string|max:500',
        ]);

        $queryString = $request->input('query');
        $results = $this->searchService->search($queryString);

        return response()->json([
            'query' => $queryString,
            'results' => $results->map(function ($vacancy) {
                return [
                    'id' => $vacancy->id,
                    'title' => $vacancy->title,
                    'description' => $vacancy->description,
                    'created_at' => $vacancy->created_at,
                    'updated_at' => $vacancy->updated_at,
                ];
            }),
            'count' => $results->count(),
        ]);
    }
}
