<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '../../components/AppLayout.vue';
import Pagination from '../../components/Pagination.vue';
import { formatDate, formatPrice } from '../../format';

defineProps({
    alerts: { type: Object, required: true },
});
</script>

<template>
    <Head title="Your alerts" />

    <AppLayout heading="Your alerts" subheading="New listings matching your saved searches.">
        <Link
            href="/"
            class="mb-6 inline-block text-sm text-slate-500 underline-offset-2 hover:underline"
        >
            Back to listings
        </Link>

        <div
            v-if="alerts.data.length === 0"
            class="rounded-xl border border-dashed border-slate-300 p-10 text-center text-slate-500"
        >
            You have no alerts yet.
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2">
            <article
                v-for="alert in alerts.data"
                :key="alert.id"
                class="rounded-xl border border-slate-200 bg-white transition hover:shadow-lg focus-within:ring-2 focus-within:ring-slate-900"
            >
                <Link
                    :href="`/listings/${alert.listing.id}`"
                    class="block p-4 focus:outline-none"
                >
                    <span class="text-xl font-bold">{{ formatPrice(alert.listing.price) }}</span>

                    <span class="mt-1 block text-slate-900">
                        {{ alert.listing.address_line_1 }}, {{ alert.listing.city }},
                        {{ alert.listing.postcode }}
                    </span>

                    <span class="mt-1 block text-sm text-slate-600">
                        {{ alert.listing.bedrooms }} bed &middot;
                        {{ alert.listing.bathrooms }} bath &middot;
                        {{ alert.listing.property_type_label }}
                    </span>

                    <span class="mt-3 block text-xs text-slate-500">
                        {{ alert.listing.branch.region }}
                    </span>

                    <time
                        :datetime="alert.created_at"
                        class="mt-2 block text-xs text-slate-400"
                    >
                        Alerted {{ formatDate(alert.created_at) }}
                    </time>
                </Link>
            </article>
        </div>

        <Pagination :meta="alerts.meta" :links="alerts.links" />
    </AppLayout>
</template>
