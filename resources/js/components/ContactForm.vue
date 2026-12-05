<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { CircleCheck, Send } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { contact } from '@/routes';
</script>

<template>
    <section
        id="contato"
        aria-labelledby="contato-titulo"
        class="auth-pitch scroll-mt-28 border-t border-white/[0.08] bg-pitch"
    >
        <div
            class="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-[1fr_1.4fr] lg:gap-16"
        >
            <div>
                <h2
                    id="contato-titulo"
                    class="font-display text-3xl font-bold text-balance"
                >
                    Fale com a gente
                </h2>
                <p class="mt-3 max-w-sm text-chalk/70">
                    Achou um erro num lance, quer narrar os jogos do seu time ou
                    tem uma ideia para o site? Mande uma mensagem: a resposta
                    chega no seu e-mail.
                </p>
            </div>

            <Form
                v-bind="contact.form()"
                :preserve-scroll="true"
                reset-on-success
                v-slot="{ errors, processing, wasSuccessful }"
                class="grid gap-5"
            >
                <div class="grid gap-5 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="contact_name">Nome</Label>
                        <Input
                            id="contact_name"
                            name="name"
                            required
                            maxlength="80"
                            autocomplete="name"
                            class="h-10"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="contact_email">E-mail</Label>
                        <Input
                            id="contact_email"
                            type="email"
                            name="email"
                            required
                            maxlength="120"
                            autocomplete="email"
                            placeholder="voce@exemplo.com"
                            class="h-10"
                        />
                        <InputError :message="errors.email" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="contact_message">Mensagem</Label>
                    <textarea
                        id="contact_message"
                        name="message"
                        required
                        minlength="10"
                        maxlength="3000"
                        rows="5"
                        class="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                    />
                    <InputError :message="errors.message" />
                </div>

                <!-- People don't see this field; bots fill it and the message is refused. -->
                <div class="hidden" aria-hidden="true">
                    <label for="contact_website">Site</label>
                    <input
                        id="contact_website"
                        name="website"
                        tabindex="-1"
                        autocomplete="off"
                    />
                </div>
                <InputError :message="errors.website" />

                <div class="flex flex-wrap items-center gap-4">
                    <Button
                        type="submit"
                        :disabled="processing"
                        class="h-10 font-semibold"
                    >
                        <Spinner v-if="processing" />
                        <Send v-else class="size-4" aria-hidden="true" />
                        Enviar mensagem
                    </Button>
                    <p
                        v-if="wasSuccessful"
                        role="status"
                        class="flex items-center gap-2 text-sm font-medium text-flood"
                    >
                        <CircleCheck class="size-4" aria-hidden="true" />
                        Mensagem enviada. Obrigado!
                    </p>
                </div>
            </Form>
        </div>
    </section>
</template>
