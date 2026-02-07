<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ teacher: Object, allocations: Array, weeklyPeriods: Number });
const isAdmin = computed(() => usePage().props.auth?.user?.role === 'admin');
const t = computed(() => props.teacher);
</script>

<template>
    <Head :title="t.full_name" />
    <AuthenticatedLayout>
        <template #header>Teacher Profile</template>

        <div class="max-w-5xl mx-auto py-6 space-y-6">
            <Link :href="route('teachers.index')" class="inline-flex items-center text-sm text-gray-600 hover:text-[#2c5f2d] font-medium">
                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Back to Teachers
            </Link>

            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="bg-gradient-to-r from-[#2c5f2d] to-[#3a7a3b] p-6 text-white">
                    <div class="flex items-center gap-6">
                        <div class="w-24 h-24 rounded-full bg-white/20 flex items-center justify-center text-3xl font-bold border-4 border-white/30 overflow-hidden">
                            <img v-if="t.photo_path" :src="'/' + t.photo_path" class="w-full h-full object-cover" />
                            <span v-else>{{ t.full_name?.charAt(0) }}</span>
                        </div>
                        <div>
                            <h1 class="text-2xl font-bold">{{ t.title }} {{ t.full_name }}</h1>
                            <p class="text-green-100 mt-1">{{ t.designation }} | {{ t.service_grade }}</p>
                            <div class="flex items-center gap-3 mt-2">
                                <span class="px-3 py-1 rounded-full text-xs font-bold" :class="t.status === 'Active' ? 'bg-green-400/30 text-green-100' : 'bg-red-400/30 text-red-100'">{{ t.status }}</span>
                                <span class="px-3 py-1 bg-white/20 rounded-full text-xs font-bold">REG: {{ t.teacher_reg_no || '-' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <!-- Personal -->
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2">Personal</h3>
                            <div class="space-y-3">
                                <div><span class="text-xs font-bold text-gray-400 uppercase">NIC</span><p class="text-sm font-medium">{{ t.nic }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Gender</span><p class="text-sm font-medium">{{ t.gender }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Date of Birth</span><p class="text-sm font-medium">{{ t.dob || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Address</span><p class="text-sm font-medium">{{ t.address || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Phone</span><p class="text-sm font-medium">{{ t.phone }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Email</span><p class="text-sm font-medium">{{ t.email || '-' }}</p></div>
                            </div>
                        </div>

                        <!-- Service -->
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2">Service Details</h3>
                            <div class="space-y-3">
                                <div><span class="text-xs font-bold text-gray-400 uppercase">EPF No</span><p class="text-sm font-medium">{{ t.epf_no || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Teacher Reg No</span><p class="text-sm font-medium">{{ t.teacher_reg_no || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Salary Increment Date</span><p class="text-sm font-medium">{{ t.salary_increment_date || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Appointment Date</span><p class="text-sm font-medium">{{ t.appointment_date || '-' }}</p></div>
                                <div><span class="text-xs font-bold text-gray-400 uppercase">Joined School</span><p class="text-sm font-medium">{{ t.date_joined_school || '-' }}</p></div>
                                <div>
                                    <span class="text-xs font-bold text-gray-400 uppercase">Subjects</span>
                                    <div class="flex flex-wrap gap-1 mt-1">
                                        <span v-for="sub in (t.subject || [])" :key="sub" class="px-2 py-0.5 bg-green-50 text-green-700 rounded text-xs font-bold border border-green-200">{{ sub }}</span>
                                        <span v-if="!t.subject?.length" class="text-sm text-gray-400">-</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Workload -->
                        <div class="space-y-4">
                            <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2">Workload</h3>
                            <div class="bg-blue-50 rounded-xl p-4 border border-blue-100 text-center">
                                <p class="text-3xl font-bold text-blue-700">{{ weeklyPeriods || 0 }}</p>
                                <p class="text-xs text-blue-500 font-bold mt-1">Periods / Week</p>
                            </div>

                            <div v-if="allocations?.length" class="space-y-2">
                                <h4 class="text-xs font-bold text-gray-500 uppercase">Current Allocations</h4>
                                <div v-for="(a, i) in allocations" :key="i" class="flex items-center gap-2 text-xs bg-gray-50 rounded-lg px-3 py-2 border">
                                    <span class="font-bold text-gray-700">{{ a.subject }}</span>
                                    <span class="text-gray-400">|</span>
                                    <span class="text-gray-500">{{ a.class }}</span>
                                </div>
                            </div>
                            <p v-else class="text-sm text-gray-400 italic">No allocations</p>
                        </div>
                    </div>

                    <div v-if="isAdmin" class="mt-6 pt-6 border-t flex gap-3">
                        <Link :href="route('teachers.edit', t.id)" class="px-4 py-2 bg-[#2c5f2d] text-white rounded-lg text-sm font-bold hover:bg-[#1e4420] transition-colors">Edit Teacher</Link>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
