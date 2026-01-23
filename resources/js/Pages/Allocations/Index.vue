<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    grades: Array,
    classes: Array,
});

const form = useForm({
    grade: '',
    class_name: '',
    stream: '', // Added stream
});

const isAL = computed(() => {
    const g = parseInt(form.grade);
    return g === 12 || g === 13;
});

const streams = [
    'Physical Science',
    'Biological Science',
    'Commerce',
    'Arts',
    'Technology'
];

const submit = () => {
    form.get(route('allocations.edit'), {
        preserveState: true, // Keep state if validation fails
    });
};
</script>

<template>
    <Head title="Select Class for Allocation" />

    <AuthenticatedLayout>
        <template #header>
            Subject Allocation
        </template>

        <div class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-md mx-auto bg-white overflow-hidden shadow-xl sm:rounded-2xl border border-gray-100 p-8">
                
                <h2 class="text-2xl font-bold text-gray-800 mb-6 text-center">Select Class</h2>
                
                <form @submit.prevent="submit" class="space-y-6">
                    <div>
                        <label for="grade" class="block text-sm font-medium text-gray-700 mb-1">Grade</label>
                        <select v-model="form.grade" id="grade" required class="w-full border-gray-300 rounded-lg focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                            <option value="" disabled>Select Grade</option>
                            <option v-for="g in grades" :key="g" :value="g">Grade {{ g }}</option>
                        </select>
                    </div>

                    <!-- Stream Dropdown for A/L -->
                    <div v-if="isAL" class="animate-fade-in-down">
                        <label for="stream" class="block text-sm font-medium text-gray-700 mb-1">Stream (A/L)</label>
                        <select v-model="form.stream" id="stream" required class="w-full border-gray-300 rounded-lg focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                            <option value="" disabled>Select Stream</option>
                            <option v-for="s in streams" :key="s" :value="s">{{ s }}</option>
                        </select>
                    </div>

                    <div>
                        <label for="class" class="block text-sm font-medium text-gray-700 mb-1">Class</label>
                        <select v-model="form.class_name" id="class" required class="w-full border-gray-300 rounded-lg focus:ring-[#2c5f2d] focus:border-[#2c5f2d]">
                            <option value="" disabled>Select Class</option>
                            <option v-for="c in classes" :key="c" :value="c">Class {{ c }}</option>
                        </select>
                    </div>

                    <button 
                        type="submit" 
                        :disabled="form.processing"
                        class="w-full flex justify-center py-3 px-4 border border-transparent rounded-xl shadow-sm text-sm font-bold text-white bg-[#2c5f2d] hover:bg-[#1e4420] focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-[#2c5f2d] transition-all"
                    >
                        Load Subjects
                    </button>
                </form>

            </div>
        </div>
    </AuthenticatedLayout>
</template>
