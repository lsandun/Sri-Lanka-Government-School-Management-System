<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ student: Object });
const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin');
const s = computed(() => props.student);
</script>

<template>
    <Head :title="s.full_name" />
    <AuthenticatedLayout>
        <template #header>Student Profile</template>

        <div class="max-w-4xl mx-auto py-6 space-y-6">
            <!-- Back Button -->
            <Link :href="route('students.index')" class="inline-flex items-center text-sm text-gray-600 hover:text-[#2c5f2d] font-medium">
                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Back to Students
            </Link>

            <!-- Profile Card -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                <!-- Header -->
                <div class="bg-gradient-to-r from-[#2c5f2d] to-[#3a7a3b] p-6 text-white">
                    <div class="flex items-center gap-6">
                        <div class="w-24 h-24 rounded-full bg-white/20 flex items-center justify-center text-3xl font-bold border-4 border-white/30 overflow-hidden">
                            <img v-if="s.photo_path" :src="'/' + s.photo_path" class="w-full h-full object-cover" />
                            <span v-else>{{ s.full_name?.charAt(0) }}</span>
                        </div>
                        <div>
                            <h1 class="text-2xl font-bold">{{ s.full_name }}</h1>
                            <p class="text-green-100 mt-1">Index: {{ s.index_number }}</p>
                            <div class="flex items-center gap-3 mt-2">
                                <span class="px-3 py-1 rounded-full text-xs font-bold" :class="s.status === 'Active' ? 'bg-green-400/30 text-green-100' : 'bg-red-400/30 text-red-100'">
                                    {{ s.status }}
                                </span>
                                <span v-if="s.grade" class="px-3 py-1 bg-white/20 rounded-full text-xs font-bold">Grade {{ s.grade }}{{ s.class ? ` - ${s.class}` : '' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Details Grid -->
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2">Personal Information</h3>
                            <div class="space-y-3">
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Date of Birth</span><p class="text-sm font-medium text-gray-900">{{ s.dob || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Gender</span><p class="text-sm font-medium text-gray-900">{{ s.gender || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Address</span><p class="text-sm font-medium text-gray-900">{{ s.address || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Admission Date</span><p class="text-sm font-medium text-gray-900">{{ s.admission_date || '-' }}</p></div>
                            </div>
                        </div>
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2">Guardian / Contact</h3>
                            <div class="space-y-3">
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Parent / Guardian</span><p class="text-sm font-medium text-gray-900">{{ s.parent_name || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Contact Number</span><p class="text-sm font-medium text-gray-900">{{ s.contact_number || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Parent Email</span><p class="text-sm font-medium text-gray-900">{{ s.parent_email || '-' }}</p></div>
                                <div v-if="s.status === 'Left'">
                                    <span class="text-xs font-bold text-red-400 uppercase">Leaving Date</span>
                                    <p class="text-sm font-medium text-red-600">{{ s.leaving_date }}</p>
                                    <span class="text-xs font-bold text-red-400 uppercase mt-2 block">Reason</span>
                                    <p class="text-sm font-medium text-red-600">{{ s.leaving_reason }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div v-if="isAdmin" class="mt-6 pt-6 border-t flex gap-3">
                        <Link :href="route('students.edit', s.id)" class="px-4 py-2 bg-[#2c5f2d] text-white rounded-lg text-sm font-bold hover:bg-[#1e4420] transition-colors">
                            Edit Student
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
