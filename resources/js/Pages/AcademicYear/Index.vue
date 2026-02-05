<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ years: Array, currentYear: Object });
const showCreate = ref(false);

const form = useForm({
    name: new Date().getFullYear().toString(),
    start_date: `${new Date().getFullYear()}-01-15`,
    end_date: `${new Date().getFullYear()}-12-15`,
});

const create = () => {
    form.post(route('academic-years.store'), {
        onSuccess: () => { showCreate.value = false; form.reset(); },
    });
};

const setActive = (id) => {
    if (confirm('Set this as the active academic year? This will affect all grade/term configurations.')) {
        router.post(route('academic-years.set-active', id));
    }
};

const updateTerm = (id, term) => {
    router.patch(route('academic-years.update-term', id), { term });
};

const destroy = (id) => {
    if (confirm('Delete this academic year?')) {
        router.delete(route('academic-years.destroy', id));
    }
};

const formatDate = (dateString) => {
    if (!dateString) return '';
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', { 
        year: 'numeric', 
        month: 'short', 
        day: '2-digit' 
    });
};
</script>

<template>
    <Head title="Academic Year Management" />
    <AuthenticatedLayout>
        <template #header>Academic Year Management</template>

        <div class="max-w-4xl mx-auto py-6 space-y-6">
            <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4">
                <p class="text-sm font-bold text-yellow-800">Only the Principal (Admin) can change academic year and term settings. This affects grades and term transitions across the entire system.</p>
            </div>

            <!-- Current Year Banner -->
            <div v-if="currentYear" class="bg-gradient-to-r from-[#2c5f2d] to-[#3a7a3b] rounded-2xl p-6 text-white">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-green-200 text-xs font-bold uppercase tracking-wide">Current Academic Year</p>
                        <h2 class="text-3xl font-bold mt-1">{{ currentYear.name }}</h2>
                        <p class="text-green-100 mt-1">{{ formatDate(currentYear.start_date) }} to {{ formatDate(currentYear.end_date) }}</p>
                    </div>
                    <div class="text-center">
                        <p class="text-green-200 text-xs font-bold uppercase">Active Term</p>
                        <div class="flex gap-2 mt-2">
                            <button v-for="t in 3" :key="t" @click="updateTerm(currentYear.id, t)"
                                class="w-12 h-12 rounded-xl font-bold text-lg transition-all"
                                :class="currentYear.current_term === t ? 'bg-white text-[#2c5f2d] shadow-lg scale-110' : 'bg-white/20 text-white hover:bg-white/30'"
                            >
                                {{ t }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-between items-center">
                <h3 class="font-bold text-gray-800">All Academic Years</h3>
                <button @click="showCreate = !showCreate" class="px-4 py-2 bg-[#2c5f2d] text-white rounded-xl text-sm font-bold hover:bg-[#1e4420]">
                    {{ showCreate ? 'Cancel' : '+ New Year' }}
                </button>
            </div>

            <!-- Create Form -->
            <form v-if="showCreate" @submit.prevent="create" class="bg-white rounded-xl shadow-sm border p-6 space-y-4">
                <div class="grid grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Name</label>
                        <input v-model="form.name" type="text" class="w-full rounded-lg border-gray-300 text-sm" required />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Start Date</label>
                        <input v-model="form.start_date" type="date" class="w-full rounded-lg border-gray-300 text-sm" required />
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">End Date</label>
                        <input v-model="form.end_date" type="date" class="w-full rounded-lg border-gray-300 text-sm" required />
                    </div>
                </div>
                <button type="submit" :disabled="form.processing" class="px-6 py-2 bg-[#2c5f2d] text-white rounded-lg text-sm font-bold hover:bg-[#1e4420]">Create</button>
            </form>

            <!-- List -->
            <div class="space-y-3">
                <div v-for="year in years" :key="year.id" class="bg-white rounded-xl shadow-sm border p-4 flex items-center justify-between hover:shadow-md transition-shadow">
                    <div class="flex items-center gap-4">
                        <div class="w-10 h-10 rounded-lg flex items-center justify-center font-bold" :class="year.is_current ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'">
                            {{ year.name?.substring(2) || '?' }}
                        </div>
                        <div>
                            <p class="font-bold text-gray-900">{{ year.name }}</p>
                            <p class="text-xs text-gray-500">{{ formatDate(year.start_date) }} - {{ formatDate(year.end_date) }} | Term {{ year.current_term }}</p>
                        </div>
                        <span v-if="year.is_current" class="px-2 py-0.5 bg-green-100 text-green-700 rounded-full text-xs font-bold">Active</span>
                    </div>
                    <div class="flex gap-2">
                        <button v-if="!year.is_current" @click="setActive(year.id)" class="px-3 py-1 bg-blue-50 text-blue-700 rounded-lg text-xs font-bold hover:bg-blue-100">Set Active</button>
                        <button v-if="!year.is_current" @click="destroy(year.id)" class="px-3 py-1 bg-red-50 text-red-600 rounded-lg text-xs font-bold hover:bg-red-100">Delete</button>
                    </div>
                </div>
                <p v-if="!years?.length" class="text-center text-gray-400 italic py-8">No academic years configured yet.</p>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
