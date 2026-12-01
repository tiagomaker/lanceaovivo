<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Código de recuperação',
            description:
                'Digite um dos códigos de recuperação que você guardou ao ativar a verificação em duas etapas.',
            buttonText: 'Usar o código do app autenticador',
        };
    }

    return {
        title: 'Código de verificação',
        description:
            'Digite o código de 6 dígitos que aparece no seu app autenticador.',
        buttonText: 'Usar um código de recuperação',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};

const toggleClass =
    'text-sm text-foreground underline decoration-current/35 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-flood';
</script>

<template>
    <Head title="Verificação em duas etapas" />

    <Form
        v-if="!showRecoveryInput"
        v-bind="store.form()"
        class="grid gap-6"
        reset-on-error
        @error="code = ''"
        #default="{ errors, processing, clearErrors }"
    >
        <input type="hidden" name="code" :value="code" />
        <div class="grid justify-items-center gap-3">
            <InputOTP
                id="otp"
                v-model="code"
                :maxlength="6"
                :disabled="processing"
                aria-label="Código de verificação"
                autofocus
            >
                <InputOTPGroup>
                    <InputOTPSlot
                        v-for="index in 6"
                        :key="index"
                        :index="index - 1"
                        class="size-11 text-lg"
                    />
                </InputOTPGroup>
            </InputOTP>
            <InputError :message="errors.code" />
        </div>

        <Button
            type="submit"
            class="h-11 w-full text-[0.9375rem] font-semibold"
            :disabled="processing"
        >
            <Spinner v-if="processing" />
            Continuar
        </Button>

        <p class="text-center">
            <button
                type="button"
                :class="toggleClass"
                @click="() => toggleRecoveryMode(clearErrors)"
            >
                {{ authConfigContent.buttonText }}
            </button>
        </p>
    </Form>

    <Form
        v-else
        v-bind="store.form()"
        class="grid gap-6"
        reset-on-error
        #default="{ errors, processing, clearErrors }"
    >
        <div class="grid gap-2">
            <Label for="recovery_code">Código de recuperação</Label>
            <Input
                id="recovery_code"
                name="recovery_code"
                type="text"
                autocomplete="one-time-code"
                spellcheck="false"
                class="h-10 font-mono tracking-wider"
                v-focus
                required
            />
            <InputError :message="errors.recovery_code" />
        </div>

        <Button
            type="submit"
            class="h-11 w-full text-[0.9375rem] font-semibold"
            :disabled="processing"
        >
            <Spinner v-if="processing" />
            Continuar
        </Button>

        <p class="text-center">
            <button
                type="button"
                :class="toggleClass"
                @click="() => toggleRecoveryMode(clearErrors)"
            >
                {{ authConfigContent.buttonText }}
            </button>
        </p>
    </Form>
</template>
