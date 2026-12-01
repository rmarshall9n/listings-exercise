<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../components/AppLayout.vue';
import Pagination from '../../components/Pagination.vue';

defineProps({
    savedSearches: { type: Object, required: true },
});

const page = usePage();

function criteriaLabel(savedSearch) {
    const criteria = [];

    if (savedSearch.property_type) {
        criteria.push(savedSearch.property_type_label);
    }
    if (savedSearch.region) {
        criteria.push(savedSearch.region);
    }
    if (savedSearch.min_bedrooms !== null) {
        criteria.push(`Min ${savedSearch.min_bedrooms} bed(s)`);
    }
    if (savedSearch.max_price !== null) {
        criteria.push(`Up to £${Number(savedSearch.max_price).toLocaleString('en-GB')}`);
    }

    return criteria.join(', ');
}

function viewListings(savedSearch) {
    const query = Object.fromEntries(
        Object.entries({
            property_type: savedSearch.property_type || undefined,
            region: savedSearch.region || undefined,
            min_bedrooms: savedSearch.min_bedrooms ?? undefined,
            max_price: savedSearch.max_price ?? undefined,
        }).filter(([, value]) => value !== '' && value !== null && value !== undefined),
    );

    router.get('/', query);
}

function deleteSearch(savedSearch) {
    if (!window.confirm('Delete this saved search?')) {
        return;
    }

    router.delete(`/saved-searches/${savedSearch.id}`, {
        preserveScroll: true,
    });
}

function formatDate(value) {
    return new Date(value).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}
</script>

<template>
    <AppLayout heading="Saved searches" subheading="Your saved property searches.">
        <div
            v-if="page.props.flash?.success"
            class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"
            role="status"
        >
            {{ page.props.flash.success }}
        </div>

        <div
            v-if="page.props.flash?.warning"
            class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            role="status"
        >
            {{ page.props.flash.warning }}
        </div>

        <Link
            href="/"
            class="mb-6 inline-block text-sm text-slate-500 underline-offset-2 hover:underline"
        >
            Back to listings
        </Link>

        <div
            v-if="savedSearches.data.length === 0"
            class="rounded-xl border border-dashed border-slate-300 p-10 text-center text-slate-500"
        >
            You have no saved searches yet.
        </div>

        <div v-else class="overflow-x-auto rounded-xl border border-slate-200">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3 font-medium">Criteria</th>
                        <th class="px-4 py-3 font-medium">Saved</th>
                        <th class="px-4 py-3 font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <tr v-for="savedSearch in savedSearches.data" :key="savedSearch.id">
                        <td class="px-4 py-3 text-slate-700">
                            {{ criteriaLabel(savedSearch) }}
                        </td>
                        <td class="px-4 py-3 text-slate-500">
                            {{ formatDate(savedSearch.created_at) }}
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <button
                                    type="button"
                                    class="text-sm font-medium text-slate-700 underline-offset-2 hover:underline"
                                    @click="viewListings(savedSearch)"
                                >
                                    View listings
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs text-slate-600 hover:bg-slate-100"
                                    @click="deleteSearch(savedSearch)"
                                >
                                    Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination :meta="savedSearches.meta" :links="savedSearches.links" />
    </AppLayout>
</template>
