<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    user: Object,
});

const profileForm = useForm({
    name: props.user.name,
    email: props.user.email,
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updateProfile = () => {
    profileForm.patch(route('profile.update'), {
        preserveScroll: true,
    });
};

const updatePassword = () => {
    passwordForm.put(route('profile.password'), {
        preserveScroll: true,
        onSuccess: () => passwordForm.reset(),
    });
};
</script>

<template>
    <Head title="My Profile" />
    <AuthenticatedLayout>
        <template #header>My Profile</template>

        <div class="max-w-3xl mx-auto py-6 space-y-8">

            <!-- Profile Info Card -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="bg-gradient-to-r from-[#2c5f2d] to-[#3a7a3b] p-6 text-white">
                    <div class="flex items-center gap-4">
                        <div class="w-16 h-16 rounded-full bg-white/20 flex items-center justify-center text-2xl font-bold border-4 border-white/30">
                            {{ user.name?.charAt(0)?.toUpperCase() }}
                        </div>
                        <div>
                            <h2 class="text-xl font-bold">{{ user.name }}</h2>
                            <p class="text-green-100 text-sm">{{ user.role === 'admin' ? 'Principal (Admin)' : 'Assistant Admin' }}</p>
                        </div>
                    </div>
                </div>

                <form @submit.prevent="updateProfile" class="p-6 space-y-5">
                    <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide border-b pb-2">Account Details</h3>

                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-1">Display Name</label>
                        <input v-model="profileForm.name" type="text" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" required />
                        <p v-if="profileForm.errors.name" class="text-red-500 text-xs mt-1">{{ profileForm.errors.name }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-1">Email (Username)</label>
                        <input v-model="profileForm.email" type="email" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" required />
                        <p v-if="profileForm.errors.email" class="text-red-500 text-xs mt-1">{{ profileForm.errors.email }}</p>
                    </div>

                    <div class="flex items-center justify-between pt-2">
                        <transition enter-active-class="transition ease-in-out" enter-from-class="opacity-0" leave-active-class="transition ease-in-out" leave-to-class="opacity-0">
                            <p v-if="profileForm.recentlySuccessful" class="text-sm font-bold text-green-600">Saved.</p>
                        </transition>
                        <button type="submit" :disabled="profileForm.processing" class="px-6 py-2.5 bg-[#2c5f2d] text-white rounded-xl text-sm font-bold hover:bg-[#1e4420] shadow-lg transition-all disabled:opacity-50">
                            {{ profileForm.processing ? 'Saving...' : 'Update Profile' }}
                        </button>
                    </div>
                </form>
            </div>

            <!-- Change Password Card -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/30">
                    <h3 class="text-lg font-bold text-gray-900">Change Password</h3>
                    <p class="text-sm text-gray-500 mt-1">Make sure to use a strong password you can remember.</p>
                </div>

                <form @submit.prevent="updatePassword" class="p-6 space-y-5">
                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-1">Current Password</label>
                        <input v-model="passwordForm.current_password" type="password" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" required />
                        <p v-if="passwordForm.errors.current_password" class="text-red-500 text-xs mt-1">{{ passwordForm.errors.current_password }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-1">New Password</label>
                        <input v-model="passwordForm.password" type="password" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" required />
                        <p v-if="passwordForm.errors.password" class="text-red-500 text-xs mt-1">{{ passwordForm.errors.password }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-bold text-gray-700 mb-1">Confirm New Password</label>
                        <input v-model="passwordForm.password_confirmation" type="password" class="w-full rounded-lg border-gray-300 focus:border-[#2c5f2d] focus:ring-[#2c5f2d] shadow-sm" required />
                    </div>

                    <div class="flex items-center justify-between pt-2">
                        <transition enter-active-class="transition ease-in-out" enter-from-class="opacity-0" leave-active-class="transition ease-in-out" leave-to-class="opacity-0">
                            <p v-if="passwordForm.recentlySuccessful" class="text-sm font-bold text-green-600">Password Changed.</p>
                        </transition>
                        <button type="submit" :disabled="passwordForm.processing" class="px-6 py-2.5 bg-[#2c5f2d] text-white rounded-xl text-sm font-bold hover:bg-[#1e4420] shadow-lg transition-all disabled:opacity-50">
                            {{ passwordForm.processing ? 'Changing...' : 'Change Password' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
