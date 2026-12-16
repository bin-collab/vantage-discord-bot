import 'dotenv/config';
import http from 'node:http';
import crypto from 'node:crypto';
import { createRequire } from 'node:module';
import { HttpsProxyAgent } from 'https-proxy-agent';
import { EnvHttpProxyAgent, ProxyAgent, setGlobalDispatcher } from 'undici';
import { LaravelInternalApiClient } from './apiClient.js';
import { createKeyedDebouncer, splitDiscordMessage, ThreadTracker } from './helpers.js';

const token = process.env.DISCORD_BOT_TOKEN;
const secret = process.env.DISCORD_INTERNAL_API_SECRET;
const laravelApiUrl = process.env.LARAVEL_API_URL || 'http://127.0.0.1:8000';
const guildId = process.env.DISCORD_GUILD_ID || null;
const enablePrivileged = process.env.ENABLE_PRIVILEGED_INTENTS === 'true';
const proxyUrl = process.env.DISCORD_PROXY_URL || null;
const heartbeatIntervalMs = Number(process.env.HEARTBEAT_INTERVAL_MS || 30_000);
const controlHost = process.env.BOT_CONTROL_HOST || '127.0.0.1';
const controlPort = Number(process.env.BOT_CONTROL_PORT || 3100);

if (!token) {
    console.error('[discord-bot] DISCORD_BOT_TOKEN is missing in .env');
    process.exit(1);
}

if (!secret) {
    console.error('[discord-bot] DISCORD_INTERNAL_API_SECRET is missing in .env');
    process.exit(1);
}

if (proxyUrl) {
    console.log(`[discord-bot] Using proxy ${proxyUrl} for Discord connections`);
    setGlobalDispatcher(
        new EnvHttpProxyAgent({
            httpProxy: proxyUrl,
            httpsProxy: proxyUrl,
            noProxy: '127.0.0.1,localhost',
        }),
    );

    const require = createRequire(import.meta.url);
    const wsModule = require('ws');
    const BaseWebSocket = wsModule.WebSocket;
    const wsAgent = new HttpsProxyAgent(proxyUrl);

    class ProxiedWebSocket extends BaseWebSocket {
        constructor(url, protocols, options = {}) {
            super(url, protocols, {
                ...options,
                agent: wsAgent,
            });
        }
    }

    wsModule.WebSocket = ProxiedWebSocket;
}

const {
    ActionRowBuilder,
    ButtonBuilder,
    ButtonStyle,
    ChannelType,
    Client,
    EmbedBuilder,
    Events,
    GatewayIntentBits,
    MessageFlags,
    PermissionFlagsBits,
    REST,
    Routes,
    SlashCommandBuilder,
} = await import('discord.js');

const api = new LaravelInternalApiClient({
    baseUrl: laravelApiUrl,
    secret,
});

const intents = [GatewayIntentBits.Guilds];
if (enablePrivileged) {
    intents.push(
        GatewayIntentBits.GuildMembers,
        GatewayIntentBits.GuildMessages,
        GatewayIntentBits.MessageContent,
    );
}

const restAgent = proxyUrl ? new ProxyAgent(proxyUrl) : undefined;
const clientOptions = { intents };
if (restAgent) {
    clientOptions.rest = { agent: restAgent };
}

const client = new Client(clientOptions);
const seenControlNonces = new Map();
const threadTracker = new ThreadTracker();
let heartbeatTimer = null;

function mapChannelType(type) {
    switch (type) {
        case ChannelType.GuildText:
            return 'text';
        case ChannelType.GuildVoice:
        case ChannelType.GuildStageVoice:
            return 'voice';
        case ChannelType.GuildCategory:
            return 'category';
        case ChannelType.GuildAnnouncement:
            return 'announcement';
        case ChannelType.GuildForum:
            return 'forum';
        default:
            return 'other';
    }
}

function toDiscordChannelType(type) {
    switch (type) {
        case 'voice':
            return ChannelType.GuildVoice;
        case 'category':
            return ChannelType.GuildCategory;
        case 'announcement':
            return ChannelType.GuildAnnouncement;
        case 'forum':
            return ChannelType.GuildForum;
        case 'text':
        default:
            return ChannelType.GuildText;
    }
}

function serializeMember(member) {
    return {
        discord_user_id: member.id,
        username: member.user.username,
        global_name: member.user.globalName || null,
        nickname: member.nickname || null,
        avatar_hash: member.user.avatar || null,
        role_ids: member.roles.cache
            .filter((role) => role.id !== member.guild.id)
            .map((role) => role.id),
        joined_at: member.joinedAt ? member.joinedAt.toISOString() : null,
    };
}

async function resolveTargetGuild(requestedGuildId = null) {
    const id = requestedGuildId || guildId;
    if (id) {
        return client.guilds.cache.get(id) || (await client.guilds.fetch(id));
    }

    return client.guilds.cache.first() || null;
}

async function buildGuildStructurePayload(guild) {
    const [channels, roles] = await Promise.all([guild.channels.fetch(), guild.roles.fetch()]);

    return {
        full_sync: true,
        guild: {
            guild_id: guild.id,
            name: guild.name,
            icon_hash: guild.icon || null,
            member_count: guild.memberCount || 0,
        },
        channels: [...channels.values()]
            .filter(Boolean)
            .map((channel) => ({
                channel_id: channel.id,
                parent_id: channel.parentId || null,
                name: channel.name,
                channel_type: mapChannelType(channel.type),
                topic: 'topic' in channel ? channel.topic || null : null,
                position: 'rawPosition' in channel ? channel.rawPosition : 0,
            })),
        roles: [...roles.values()]
            .filter((role) => role.id !== guild.id)
            .map((role) => ({
                role_id: role.id,
                name: role.name,
                color: role.color,
                position: role.position,
                is_managed: role.managed,
            })),
    };
}

async function fetchNonBotMembers(guild) {
    if (!enablePrivileged) {
        return [];
    }

    const collected = new Map();

    try {
        let after;
        while (true) {
            const batch = await guild.members.list({ limit: 1000, ...(after ? { after } : {}) });
            for (const [id, member] of batch) {
                collected.set(id, member);
            }
            if (batch.size < 1000) {
                break;
            }
            after = batch.last()?.id;
            if (!after) {
                break;
            }
        }
    } catch (listErr) {
        console.warn('[discord-bot] REST guild.members.list failed, falling back to gateway/cache:', listErr?.message || listErr);
        try {
            const fetchedMembers = await guild.members.fetch();
            for (const [id, member] of fetchedMembers) {
                collected.set(id, member);
            }
        } catch (fetchErr) {
            console.warn('[discord-bot] Gateway guild.members.fetch failed, using cached members:', fetchErr?.message || fetchErr);
            for (const [id, member] of guild.members.cache) {
                collected.set(id, member);
            }
        }
    }

    return [...collected.values()]
        .filter((member) => !member.user.bot)
        .map(serializeMember);
}

async function syncGuildStructureOnly(targetGuildId = null) {
    const guild = await resolveTargetGuild(targetGuildId);
    if (!guild) {
        throw new Error('No Discord guild found for this bot.');
    }

    const structurePayload = await buildGuildStructurePayload(guild);
    const structureResult = await api.syncStructure(structurePayload);

    return { guild, structureResult };
}

async function syncGuildAll(targetGuildId = null) {
    const { guild, structureResult } = await syncGuildStructureOnly(targetGuildId);

    let membersSynced = 0;
    const nonBotMembers = await fetchNonBotMembers(guild);
    for (let i = 0; i < nonBotMembers.length; i += 100) {
        const batch = nonBotMembers.slice(i, i + 100);
        const res = await api.syncMembers({
            guild_id: guild.id,
            guild_name: guild.name,
            event_type: i === 0 ? 'full_sync' : 'member_update',
            members: batch,
        });
        membersSynced += res.synced || batch.length;
    }

    return {
        guild_id: guild.id,
        guild_name: guild.name,
        channels_synced: structureResult.channels_count || 0,
        roles_synced: structureResult.roles_count || 0,
        members_synced: membersSynced,
    };
}

async function handleModerationForMessage(message) {
    if (!message.guild || !message.author || message.author.bot) {
        return false;
    }

    const content = message.content || '';
    if (!content.trim()) {
        return false;
    }

    const roleIds = message.member
        ? message.member.roles.cache.filter((r) => r.id !== message.guild.id).map((r) => r.id)
        : [];

    let decision;
    try {
        decision = await api.moderateMessage({
            guild_id: message.guild.id,
            channel_id: message.channel.id,
            parent_channel_id: message.channel.isThread() ? (message.channel.parentId || null) : null,
            discord_user_id: message.author.id,
            username: message.author.username,
            discord_message_id: message.id,
            content,
            is_thread: message.channel.isThread(),
            role_ids: roleIds,
        });
    } catch (error) {
        console.error('[discord-bot] Moderation check failed:', error.message);
        return false;
    }

    if (!decision?.flagged) {
        return false;
    }

    if (decision.delete_message && message.deletable) {
        try {
            await message.delete();
        } catch (error) {
            console.error('[discord-bot] Failed to delete flagged message:', error.message);
        }
    }

    if (decision.warning_message && 'send' in message.channel) {
        try {
            const notice = await message.channel.send(`<@${message.author.id}> ${decision.warning_message}`);
            setTimeout(() => {
                notice.delete().catch(() => {});
            }, 10_000);
        } catch {
            // Ignore if bot cannot send in channel.
        }
    }

    if (decision.kick_user) {
        if (message.member?.kickable) {
            try {
                await message.member.kick(`PCMS 风控自动踢出 (${decision.rule_name})`);
            } catch (error) {
                console.error('[discord-bot] Failed to kick member:', error.message);
            }
        } else {
            console.warn('[discord-bot] Member is not kickable by bot:', message.author.id);
        }
    } else if (decision.timeout_seconds > 0 && message.member?.moderatable) {
        try {
            await message.member.timeout(decision.timeout_seconds * 1000, `PCMS 风控自动处置 (${decision.rule_name})`);
        } catch (error) {
            console.error('[discord-bot] Failed to timeout member:', error.message);
        }
    }

    if (decision.compliance_alert?.channel_id) {
        try {
            const alertChannel = await message.guild.channels.fetch(String(decision.compliance_alert.channel_id));
            if (alertChannel && 'send' in alertChannel) {
                const embed = new EmbedBuilder()
                    .setColor(0xdc2626)
                    .setTitle(`合规风控升级告警 (#${decision.compliance_alert.event_id})`)
                    .addFields(
                        { name: '触发规则', value: String(decision.compliance_alert.rule_name), inline: true },
                        { name: '风险等级', value: String(decision.compliance_alert.risk_level), inline: true },
                        { name: '成员', value: `<@${decision.compliance_alert.discord_user_id}> (${decision.compliance_alert.username})`, inline: true },
                        { name: '来源频道', value: `<#${decision.compliance_alert.source_channel_id}>`, inline: true },
                        { name: '命中特征', value: (decision.compliance_alert.matched_terms || []).join(', ') || '-', inline: true },
                        { name: '内容摘录', value: decision.compliance_alert.excerpt || '-' },
                    )
                    .setTimestamp();

                await alertChannel.send({ embeds: [embed] });
            }
        } catch (error) {
            console.error('[discord-bot] Failed to send compliance alert:', error.message);
        }
    }

    return true;
}

async function openTicketWithThread({ interaction, categoryCode, subject, description }) {
    const created = await api.createTicket({
        guild_id: interaction.guildId,
        channel_id: interaction.channelId,
        thread_id: null,
        discord_user_id: interaction.user.id,
        username: interaction.user.username,
        category_code: categoryCode || 'general_support',
        subject,
        description,
    });

    const targetChannelId = created.target_channel_id || interaction.channelId;
    let targetChannel = interaction.channel;
    if (targetChannelId && targetChannelId !== interaction.channelId && interaction.guild) {
        const fetched = await interaction.guild.channels.fetch(String(targetChannelId)).catch(() => null);
        if (fetched && 'threads' in fetched) {
            targetChannel = fetched;
        }
    }

    let thread = null;
    if (targetChannel && 'threads' in targetChannel) {
        try {
            thread = await targetChannel.threads.create({
                name: `ticket-${created.ticket_number || interaction.user.username}`.slice(0, 90),
                type: ChannelType.PrivateThread,
                reason: `PCMS Ticket: ${subject}`,
            });
            await thread.members.add(interaction.user.id);
            if (created.staff_discord_id) {
                await thread.members.add(String(created.staff_discord_id)).catch(() => {});
            }
        } catch (error) {
            console.warn('[discord-bot] Private thread creation skipped:', error.message);
            thread = null;
        }
    }

    if (thread) {
        threadTracker.markTicketThread(thread.id);
        await api.attachTicketThread(created.ticket_id, {
            channel_id: targetChannel.id,
            thread_id: thread.id,
        }).catch((error) => {
            console.warn('[discord-bot] Failed to attach ticket thread:', error.message);
        });

        const assigneeNotice = created.staff_discord_id
            ? `\n📌 本工单已自动指派给专员 <@${created.staff_discord_id}>（${created.staff_name || '客服'}）跟进处理。`
            : created.staff_name
                ? `\n📌 本工单已自动指派给专员 ${created.staff_name} 跟进处理。`
                : '';

        try {
            await thread.send(
                `您好 <@${interaction.user.id}>，您的工单 **${created.ticket_number}**（${created.category}）已创建。\n后续专员回复与您的补充说明均可在此私密讨论串同步，**切勿在公开频道发布个人账户密码或敏感资金信息**。${assigneeNotice}`,
            );
        } catch (error) {
            console.warn('[discord-bot] Failed to send ticket welcome message:', error.message);
        }
    }

    return { created, thread };
}

async function reportHeartbeat() {
    if (!client.isReady()) {
        return;
    }

    const latency = Math.max(0, Math.round(client.ws.ping));
    const payload = {
        guild_id: guildId,
        status: 'online',
        latency_ms: latency,
        guild_count: client.guilds.cache.size,
        uptime_seconds: Math.floor(process.uptime()),
        bot_tag: client.user?.tag || null,
    };

    try {
        await api.sendHeartbeat(payload);
    } catch (error) {
        console.error('[discord-bot] Heartbeat failed:', error.message);
    }
}

async function registerSlashCommands() {
    const commands = [
        new SlashCommandBuilder()
            .setName('health')
            .setDescription('检查 Discord Bot 与 PCMS 后台的连通状态')
            .toJSON(),
        new SlashCommandBuilder()
            .setName('sync-structure')
            .setDescription('立即将当前服务器的频道、身份组与成员同步到 PCMS 后台')
            .setDefaultMemberPermissions(PermissionFlagsBits.ManageGuild)
            .toJSON(),
        new SlashCommandBuilder()
            .setName('faq')
            .setDescription('向 Vantage 合作伙伴 AI FAQ 助理提问')
            .addStringOption((opt) => opt.setName('question').setDescription('您想咨询的问题').setRequired(true))
            .toJSON(),
        new SlashCommandBuilder()
            .setName('ticket')
            .setDescription('创建私有支援或账户问题工单（转人工专员处理）')
            .addStringOption((opt) => opt.setName('subject').setDescription('问题标题').setRequired(true))
            .addStringOption((opt) =>
                opt
                    .setName('category')
                    .setDescription('工单分类')
                    .setRequired(true)
                    .addChoices(
                        { name: 'General Support', value: 'general_support' },
                        { name: 'Account', value: 'account' },
                        { name: 'Deposit & Withdrawal', value: 'deposit_withdrawal' },
                        { name: 'Platform', value: 'platform' },
                        { name: 'Verification (KYC)', value: 'verification' },
                        { name: 'Compliance', value: 'compliance' },
                        { name: 'Technical', value: 'technical' },
                        { name: 'Other', value: 'other' },
                    ),
            )
            .addStringOption((opt) => opt.setName('description').setDescription('详细描述').setRequired(true))
            .toJSON(),
        new SlashCommandBuilder()
            .setName('my-ticket')
            .setDescription('查看您本人提交的工单处理进度')
            .toJSON(),
        new SlashCommandBuilder()
            .setName('webinar-checkin')
            .setDescription('正在进行的每月网络研讨会现场签到')
            .toJSON(),
    ];

    const restOptions = { version: '10' };
    if (restAgent) {
        restOptions.agent = restAgent;
    }

    const rest = new REST(restOptions).setToken(token);
    try {
        if (guildId) {
            await rest.put(Routes.applicationGuildCommands(client.user.id, guildId), { body: commands });
            console.log(`[discord-bot] Registered guild slash commands for guild ${guildId}`);
        } else {
            await rest.put(Routes.applicationCommands(client.user.id), { body: commands });
            console.log('[discord-bot] Registered global slash commands');
        }
    } catch (error) {
        console.error('[discord-bot] Failed to register slash commands:', error.message);
    }
}

client.once(Events.ClientReady, async (readyClient) => {
    console.log(`[discord-bot] Logged in as ${readyClient.user.tag} (guilds: ${readyClient.guilds.cache.size})`);

    await registerSlashCommands();
    await reportHeartbeat();

    try {
        const syncSummary = await syncGuildAll();
        console.log('[discord-bot] Initial guild sync complete:', syncSummary);
    } catch (error) {
        console.error('[discord-bot] Initial guild sync failed:', error.message);
    }

    try {
        await api.sendEvent(
            {
                event_type: 'bot.ready',
                guild_id: guildId,
                status: 'online',
                latency_ms: Math.max(0, Math.round(readyClient.ws.ping)),
                payload: {
                    bot_tag: readyClient.user.tag,
                    guild_count: readyClient.guilds.cache.size,
                    privileged_intents: enablePrivileged,
                },
            },
            `bot-ready-${Date.now()}`,
        );
    } catch (error) {
        console.error('[discord-bot] Failed to report ready event:', error.message);
    }

    if (heartbeatTimer) {
        clearInterval(heartbeatTimer);
    }
    heartbeatTimer = setInterval(reportHeartbeat, heartbeatIntervalMs);
});

client.on(Events.MessageCreate, async (message) => {
    const flagged = await handleModerationForMessage(message);
    if (flagged) {
        return;
    }

    if (!message.guild || !message.author || message.author.bot) {
        return;
    }

    if (message.channel.isThread() && threadTracker.shouldInspectThread(message.channel.id)) {
        try {
            const syncRes = await api.replyTicketFromThread({
                discord_thread_id: message.channel.id,
                discord_user_id: message.author.id,
                username: message.author.username,
                discord_message_id: message.id,
                message: message.content || '(空消息)',
            });
            if (syncRes?.matched === false) {
                threadTracker.markNonTicketThread(message.channel.id);
            } else if (syncRes?.matched === true) {
                threadTracker.markTicketThread(message.channel.id);
            }
            if (syncRes?.acknowledged && syncRes.sender_type === 'staff') {
                await message.react('✅').catch(() => {});
            }
        } catch {
            // Non-ticket thread or unauthorized poster ignored silently.
        }
    }

    if (client.user && message.mentions.has(client.user) && !message.mentions.everyone) {
        const question = message.content.replace(new RegExp(`<@!?${client.user.id}>`, 'g'), '').trim();
        if (!question) {
            await message.reply('请在 `@` 我时附上您的问题，或直接使用 `/faq` 命令提问！');
            return;
        }

        try {
            await message.channel.sendTyping();
            const replyPayload = await buildFaqReplyPayload({
                guildId: message.guild.id,
                channelId: message.channel.id,
                discordUserId: message.author.id,
                username: message.author.username,
                question,
            });
            await message.reply(replyPayload);
        } catch (error) {
            await message.reply(`FAQ 查询失败：${error.message}`);
        }
    }
});

client.on(Events.MessageUpdate, async (_oldMessage, newMessage) => {
    try {
        const fullMessage = newMessage.partial ? await newMessage.fetch() : newMessage;
        await handleModerationForMessage(fullMessage);
    } catch {
        // Ignore deleted/unfetchable messages.
    }
});

client.on(Events.GuildMemberAdd, async (member) => {
    if (member.user.bot) return;
    try {
        const res = await api.syncMembers({
            guild_id: member.guild.id,
            guild_name: member.guild.name,
            event_type: 'member_add',
            members: [serializeMember(member)],
        });

        if (res?.assign_role_id) {
            try {
                const roleId = String(res.assign_role_id);
                if (!member.roles.cache.has(roleId)) {
                    await member.roles.add(roleId, 'PCMS auto-assign join role');
                }
            } catch (roleErr) {
                console.error('[discord-bot] Failed to auto-assign join role:', roleErr.message);
            }
        }

        if (res?.welcome_delivery?.content) {
            const delivery = res.welcome_delivery;
            const mode = delivery.mode || 'channel';
            const content = String(delivery.content);
            let sentByDm = false;

            if (mode === 'dm' || mode === 'dm_or_channel') {
                try {
                    await member.send({ content });
                    sentByDm = true;
                } catch (dmErr) {
                    console.warn('[discord-bot] Failed to send welcome DM:', dmErr.message);
                }
            }

            if (!sentByDm && (mode === 'channel' || mode === 'dm_or_channel') && delivery.channel_id) {
                try {
                    const welcomeChannel = await member.guild.channels.fetch(String(delivery.channel_id));
                    if (welcomeChannel && 'send' in welcomeChannel) {
                        await welcomeChannel.send({ content });
                    }
                } catch (welcomeErr) {
                    console.error('[discord-bot] Failed to send welcome message:', welcomeErr.message);
                }
            }
        }
    } catch (error) {
        console.error('[discord-bot] GuildMemberAdd sync failed:', error.message);
    }
});

client.on(Events.GuildMemberUpdate, async (_oldMember, newMember) => {
    if (newMember.user.bot) return;
    try {
        await api.syncMembers({
            guild_id: newMember.guild.id,
            guild_name: newMember.guild.name,
            event_type: 'member_update',
            members: [serializeMember(newMember)],
        });
    } catch (error) {
        console.error('[discord-bot] GuildMemberUpdate sync failed:', error.message);
    }
});

client.on(Events.GuildMemberRemove, async (member) => {
    if (member.user?.bot) return;
    try {
        await api.syncMembers({
            guild_id: member.guild.id,
            guild_name: member.guild.name,
            event_type: 'member_remove',
            members: [{ discord_user_id: member.id }],
        });
    } catch (error) {
        console.error('[discord-bot] GuildMemberRemove sync failed:', error.message);
    }
});

const scheduleStructureSync = createKeyedDebouncer(
    async (entityGuildId) => {
        await syncGuildStructureOnly(entityGuildId);
    },
    3000,
    (entityGuildId, error) => {
        console.error(`[discord-bot] Debounced structure sync failed for guild ${entityGuildId}:`, error.message);
    },
);

for (const eventName of [
    Events.ChannelCreate,
    Events.ChannelUpdate,
    Events.ChannelDelete,
    Events.GuildRoleCreate,
    Events.GuildRoleUpdate,
    Events.GuildRoleDelete,
]) {
    client.on(eventName, (entity) => {
        const entityGuildId = entity.guild?.id || guildId;
        if (!entityGuildId) return;
        scheduleStructureSync(entityGuildId);
    });
}

async function buildFaqReplyPayload({ guildId: targetGuildId, channelId, discordUserId, username, question }) {
    const result = await api.askAiFaq({
        guild_id: targetGuildId,
        channel_id: channelId,
        discord_user_id: discordUserId,
        username,
        question,
    });

    const answerText = String(result.answer || '');
    const safeDescription = answerText.length > 4090 ? `${answerText.slice(0, 4087)}...` : answerText;

    const embed = new EmbedBuilder()
        .setColor(result.decision_type === 'refused_investment_advice' ? 0xdc2626 : 0x0284c7)
        .setTitle('Vantage 合作伙伴 FAQ 助理')
        .setDescription(safeDescription)
        .setFooter({
            text: result.sources?.length
                ? `来源：${result.sources.join('、')}`
                : '仅提供运营规则说明，不构成交易或投资建议',
        });

    const components = [];
    if (result.conversation_id) {
        const row = new ActionRowBuilder().addComponents(
            new ButtonBuilder()
                .setCustomId(`faq:up:${result.conversation_id}`)
                .setLabel('有帮助')
                .setStyle(ButtonStyle.Success),
            new ButtonBuilder()
                .setCustomId(`faq:down:${result.conversation_id}`)
                .setLabel('没帮助')
                .setStyle(ButtonStyle.Secondary),
        );

        if (result.should_offer_ticket) {
            row.addComponents(
                new ButtonBuilder()
                    .setCustomId(`faq:escalate:${result.conversation_id}`)
                    .setLabel('转人工工单')
                    .setStyle(ButtonStyle.Primary),
            );
        }

        components.push(row);
    }

    return { embeds: [embed], components };
}

client.on(Events.InteractionCreate, async (interaction) => {
    if (interaction.isButton()) {
        const [prefix, action, conversationId] = interaction.customId.split(':');
        if (prefix === 'faq') {
            if (action === 'up' || action === 'down') {
                try {
                    await api.sendAiFeedback({
                        conversation_id: Number(conversationId),
                        discord_user_id: interaction.user.id,
                        rating: action === 'up' ? 1 : -1,
                    });
                    await interaction.reply({
                        content: action === 'up' ? '感谢您的肯定！' : '已记录您的反馈，我们将持续完善内部知识库。',
                        flags: MessageFlags.Ephemeral,
                    });
                } catch (error) {
                    await interaction.reply({
                        content: `记录反馈失败：${error.message}`,
                        flags: MessageFlags.Ephemeral,
                    });
                }
                return;
            }

            if (action === 'escalate') {
                await interaction.deferReply({ flags: MessageFlags.Ephemeral });
                try {
                    const { created, thread } = await openTicketWithThread({
                        interaction,
                        categoryCode: 'general_support',
                        subject: `FAQ 转人工支援 (#${conversationId})`,
                        description: `伙伴在 AI FAQ 对话 #${conversationId} 请求人工专员进一步协助。`,
                    });

                    await interaction.editReply({
                        content: thread
                            ? `已为您转接人工工单 **${created.ticket_number}**，请前往私有讨论串 <#${thread.id}> 继续沟通。`
                            : `已为您转接人工工单 **${created.ticket_number}**，专员将尽快处理。`,
                    });
                } catch (error) {
                    await interaction.editReply({ content: `转人工失败：${error.message}` });
                }
                return;
            }
        }
        return;
    }

    if (!interaction.isChatInputCommand()) {
        return;
    }

    if (interaction.commandName === 'health') {
        await interaction.deferReply({ flags: MessageFlags.Ephemeral });

        let backendStatus = 'unreachable';
        try {
            const health = await api.fetchHealth();
            backendStatus = `${health.status} (DB: ${health.database})`;
        } catch (error) {
            backendStatus = `error (${error.message})`;
        }

        await interaction.editReply({
            content: [
                `**Bot 状态**: Online (${client.user?.tag})`,
                `**WebSocket 延迟**: ${Math.max(0, Math.round(client.ws.ping))} ms`,
                `**已加入服务器数**: ${client.guilds.cache.size}`,
                `**PCMS 后台连通性**: ${backendStatus}`,
            ].join('\n'),
        });
        return;
    }

    if (interaction.commandName === 'sync-structure') {
        await interaction.deferReply({ flags: MessageFlags.Ephemeral });
        try {
            const result = await syncGuildAll(interaction.guildId);
            await interaction.editReply({
                content: `同步完成：频道 **${result.channels_synced}** 个，身份组 **${result.roles_synced}** 个，成员 **${result.members_synced}** 名。`,
            });
        } catch (error) {
            await interaction.editReply({
                content: `同步失败：${error.message}`,
            });
        }
        return;
    }

    if (interaction.commandName === 'faq') {
        const question = interaction.options.getString('question', true);
        await interaction.deferReply({ flags: MessageFlags.Ephemeral });

        try {
            const replyPayload = await buildFaqReplyPayload({
                guildId: interaction.guildId,
                channelId: interaction.channelId,
                discordUserId: interaction.user.id,
                username: interaction.user.username,
                question,
            });
            await interaction.editReply(replyPayload);
        } catch (error) {
            await interaction.editReply({ content: `FAQ 查询失败：${error.message}` });
        }
        return;
    }

    if (interaction.commandName === 'ticket') {
        const subject = interaction.options.getString('subject', true);
        const categoryCode = interaction.options.getString('category', true);
        const description = interaction.options.getString('description', true);

        await interaction.deferReply({ flags: MessageFlags.Ephemeral });
        try {
            const { created, thread } = await openTicketWithThread({
                interaction,
                categoryCode,
                subject,
                description,
            });

            await interaction.editReply({
                content: thread
                    ? `工单 **${created.ticket_number}** 创建成功！请前往私密线程 <#${thread.id}> 查看及补充信息。`
                    : `工单 **${created.ticket_number}** 创建成功！您可以使用 \`/my-ticket\` 查看进度。`,
            });
        } catch (error) {
            await interaction.editReply({ content: `创建工单失败：${error.message}` });
        }
        return;
    }

    if (interaction.commandName === 'my-ticket') {
        await interaction.deferReply({ flags: MessageFlags.Ephemeral });
        try {
            const data = await api.fetchMyTickets(interaction.user.id);
            const tickets = data?.tickets || [];

            if (tickets.length === 0) {
                await interaction.editReply({ content: '您目前没有任何提交的工单记录。' });
                return;
            }

            const lines = tickets.map(
                (t) => `• **${t.ticket_number}** [${t.status}] (${t.category}) — ${t.subject}`,
            );

            await interaction.editReply({
                content: `**您的最近工单记录：**\n${lines.join('\n')}`,
            });
        } catch (error) {
            await interaction.editReply({ content: `查询工单失败：${error.message}` });
        }
        return;
    }

    if (interaction.commandName === 'webinar-checkin') {
        await interaction.deferReply({ flags: MessageFlags.Ephemeral });
        try {
            const res = await api.webinarCheckin({
                guild_id: interaction.guildId,
                discord_user_id: interaction.user.id,
            });
            await interaction.editReply({
                content: `签到成功！感谢参与研讨会 **${res.webinar_title}**。`,
            });
        } catch (error) {
            await interaction.editReply({ content: `签到失败：${error.message}` });
        }
    }
});

client.on(Events.Error, async (error) => {
    console.error('[discord-bot] Client error:', error);
    try {
        await api.sendEvent({
            event_type: 'bot.error',
            guild_id: guildId,
            status: 'error',
            payload: { message: error.message },
        });
    } catch {
        // Ignore recursive failure logs.
    }
});

client.on(Events.ShardDisconnect, async (event, shardId) => {
    console.warn(`[discord-bot] Shard ${shardId} disconnected (code ${event.code})`);
    try {
        await api.sendEvent({
            event_type: 'bot.disconnected',
            guild_id: guildId,
            status: 'disconnected',
            payload: { shard_id: shardId, code: event.code },
        });
    } catch {
        // Ignore if backend is offline.
    }
});

function verifySignedControlRequest(req, rawBody) {
    const timestamp = req.headers['x-bot-timestamp'];
    const nonce = req.headers['x-bot-nonce'];
    const signature = req.headers['x-bot-signature'];

    if (typeof timestamp !== 'string' || !/^\d+$/.test(timestamp) || typeof nonce !== 'string' || !nonce || typeof signature !== 'string') {
        return { ok: false, message: 'Missing signature headers.' };
    }

    const nowSec = Math.floor(Date.now() / 1000);
    if (Math.abs(nowSec - Number(timestamp)) > 300) {
        return { ok: false, message: 'Timestamp outside allowed window.' };
    }

    for (const [k, exp] of seenControlNonces.entries()) {
        if (exp < nowSec) seenControlNonces.delete(k);
    }
    if (seenControlNonces.has(nonce)) {
        return { ok: false, message: 'Replay nonce detected.' };
    }
    seenControlNonces.set(nonce, nowSec + 300);

    const expected = crypto
        .createHmac('sha256', secret)
        .update(`${timestamp}.${nonce}.${rawBody}`)
        .digest('hex');

    if (signature.length !== expected.length || !crypto.timingSafeEqual(Buffer.from(signature), Buffer.from(expected))) {
        return { ok: false, message: 'Invalid signature.' };
    }

    return { ok: true };
}

function readRequestBody(req) {
    return new Promise((resolve, reject) => {
        const chunks = [];
        req.on('data', (chunk) => chunks.push(chunk));
        req.on('end', () => resolve(Buffer.concat(chunks).toString('utf8')));
        req.on('error', reject);
    });
}

function sendJson(res, statusCode, payload) {
    res.writeHead(statusCode, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(payload));
}

const controlServer = http.createServer(async (req, res) => {
    if (req.method === 'GET' && req.url === '/health') {
        sendJson(res, 200, {
            status: client.isReady() ? 'online' : 'connecting',
            bot_tag: client.user?.tag || null,
            latency_ms: client.isReady() ? Math.max(0, Math.round(client.ws.ping)) : null,
            guild_count: client.guilds.cache.size,
            uptime_seconds: Math.floor(process.uptime()),
        });
        return;
    }

    if (req.method === 'POST' && req.url?.startsWith('/actions/')) {
        const rawBody = await readRequestBody(req);
        const auth = verifySignedControlRequest(req, rawBody);
        if (!auth.ok) {
            sendJson(res, 401, { message: auth.message });
            return;
        }

        if (!client.isReady()) {
            sendJson(res, 503, { message: 'Discord client is not ready yet.' });
            return;
        }

        let body = {};
        try {
            body = rawBody ? JSON.parse(rawBody) : {};
        } catch {
            sendJson(res, 400, { message: 'Invalid JSON payload.' });
            return;
        }

        try {
            if (req.url === '/actions/sync-now') {
                const includeMembers = body.include_members !== false;

                if (body.return_snapshot) {
                    const guild = await resolveTargetGuild(body.guild_id || null);
                    if (!guild) {
                        throw new Error('No Discord guild found for this bot.');
                    }

                    const [structure, members] = await Promise.all([
                        buildGuildStructurePayload(guild),
                        includeMembers ? fetchNonBotMembers(guild) : Promise.resolve([]),
                    ]);

                    sendJson(res, 200, {
                        guild_id: guild.id,
                        guild_name: guild.name,
                        structure,
                        members,
                    });
                    return;
                }

                if (!includeMembers) {
                    const { guild, structureResult } = await syncGuildStructureOnly(body.guild_id || null);
                    sendJson(res, 200, {
                        guild_id: guild.id,
                        guild_name: guild.name,
                        channels_synced: structureResult.channels_synced ?? 0,
                        roles_synced: structureResult.roles_synced ?? 0,
                        members_synced: 0,
                    });
                    return;
                }

                const summary = await syncGuildAll(body.guild_id || null);
                sendJson(res, 200, summary);
                return;
            }

            if (req.url === '/actions/sync-member-roles') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const member = await guild.members.fetch(String(body.discord_user_id));
                const removeIds = Array.isArray(body.remove_role_ids) ? body.remove_role_ids.map(String) : [];
                const addIds = Array.isArray(body.add_role_ids) ? body.add_role_ids.map(String) : [];

                for (const roleId of removeIds) {
                    if (member.roles.cache.has(roleId)) {
                        await member.roles.remove(roleId, 'PCMS tier sync');
                    }
                }
                for (const roleId of addIds) {
                    if (!member.roles.cache.has(roleId)) {
                        await member.roles.add(roleId, 'PCMS tier sync');
                    }
                }

                const refreshed = await guild.members.fetch({ user: member.id, force: true });
                const currentRoleIds = refreshed.roles.cache
                    .filter((role) => role.id !== guild.id)
                    .map((role) => role.id);

                sendJson(res, 200, {
                    discord_user_id: member.id,
                    role_ids: currentRoleIds,
                });
                return;
            }

            if (req.url === '/actions/sync-channel-permissions') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const channel = await guild.channels.fetch(String(body.channel_id));
                if (!channel || !('permissionOverwrites' in channel)) {
                    throw new Error('Channel not found or does not support permission overwrites.');
                }

                const overwrites = Array.isArray(body.overwrites) ? body.overwrites : [];
                const managedRoleIds = Array.isArray(body.managed_role_ids) ? body.managed_role_ids.map(String) : [];
                const keepRoleIds = new Set(overwrites.map((item) => String(item.role_id)));

                for (const roleId of managedRoleIds) {
                    if (!keepRoleIds.has(roleId) && channel.permissionOverwrites.cache.has(roleId)) {
                        await channel.permissionOverwrites.delete(roleId, 'PCMS removed channel access rule');
                    }
                }

                if (body.restrict_everyone) {
                    await channel.permissionOverwrites.edit(guild.id, {
                        ViewChannel: false,
                        SendMessages: false,
                    });
                }

                for (const item of overwrites) {
                    const roleId = String(item.role_id);
                    const mode = String(item.access_mode);

                    if (mode === 'none') {
                        await channel.permissionOverwrites.edit(roleId, {
                            ViewChannel: false,
                            SendMessages: false,
                        });
                    } else if (mode === 'read') {
                        await channel.permissionOverwrites.edit(roleId, {
                            ViewChannel: true,
                            SendMessages: false,
                        });
                    } else if (mode === 'read_write') {
                        await channel.permissionOverwrites.edit(roleId, {
                            ViewChannel: true,
                            SendMessages: true,
                        });
                    }
                }

                sendJson(res, 200, {
                    channel_id: channel.id,
                    applied: overwrites.length,
                    restricted_everyone: Boolean(body.restrict_everyone),
                });
                return;
            }

            if (req.url === '/actions/ensure-role') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const targetName = String(body.name || '').trim().slice(0, 100);
                if (!targetName) {
                    sendJson(res, 422, { error: 'Role name is required.' });
                    return;
                }

                const roles = await guild.roles.fetch();
                let role = [...roles.values()].find(
                    (item) => item.id !== guild.id && !item.managed && item.name.trim().toLowerCase() === targetName.toLowerCase(),
                );
                let created = false;

                if (!role) {
                    role = await guild.roles.create({
                        name: targetName,
                        color: Number(body.color) || 0,
                        reason: 'PCMS auto-provision partner tier role',
                    });
                    created = true;
                }

                sendJson(res, created ? 201 : 200, {
                    role_id: role.id,
                    name: role.name,
                    color: role.color,
                    position: role.position,
                    is_managed: Boolean(role.managed),
                    created,
                });
                return;
            }

            if (req.url === '/actions/create-role') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const name = String(body.name || '').trim().slice(0, 100);
                if (!name) {
                    sendJson(res, 422, { error: '身份组名称不能为空。' });
                    return;
                }

                const role = await guild.roles.create({
                    name,
                    color: Number(body.color) || 0,
                    reason: 'PCMS admin created role',
                });

                sendJson(res, 201, {
                    role_id: role.id,
                    name: role.name,
                    color: role.color,
                    position: role.position,
                    is_managed: Boolean(role.managed),
                });
                return;
            }

            if (req.url === '/actions/update-role') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const role = await guild.roles.fetch(String(body.role_id));
                if (!role) throw new Error('Role not found');
                if (role.managed) {
                    sendJson(res, 422, { error: '系统托管身份组不支持修改。' });
                    return;
                }

                const editPayload = {};
                if (typeof body.name === 'string' && body.name.trim()) {
                    editPayload.name = body.name.trim().slice(0, 100);
                }
                if ('color' in body) {
                    editPayload.color = Number(body.color) || 0;
                }

                const updated = await role.edit(editPayload, 'PCMS admin updated role');
                sendJson(res, 200, {
                    role_id: updated.id,
                    name: updated.name,
                    color: updated.color,
                    position: updated.position,
                    is_managed: Boolean(updated.managed),
                });
                return;
            }

            if (req.url === '/actions/delete-role') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                try {
                    const role = await guild.roles.fetch(String(body.role_id));
                    if (role) {
                        if (role.managed) {
                            sendJson(res, 422, { error: '系统托管身份组不支持删除。' });
                            return;
                        }
                        await role.delete(String(body.reason || 'PCMS admin deleted role'));
                    }
                    sendJson(res, 200, { deleted: true, role_id: String(body.role_id) });
                } catch (err) {
                    if (err?.code === 10011) {
                        sendJson(res, 200, { deleted: true, already_missing: true, role_id: String(body.role_id) });
                        return;
                    }
                    throw err;
                }
                return;
            }

            if (req.url === '/actions/create-channel') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const channelType = toDiscordChannelType(String(body.channel_type || 'text'));
                const createOptions = {
                    name: String(body.name || 'new-channel').slice(0, 100),
                    type: channelType,
                    reason: 'PCMS admin created channel',
                };

                if (channelType !== ChannelType.GuildCategory && body.parent_id) {
                    const parentId = String(body.parent_id);
                    const parentChannel = await guild.channels.fetch(parentId).catch(() => null);
                    if (!parentChannel || parentChannel.type !== ChannelType.GuildCategory) {
                        sendJson(res, 422, { error: '所选分类在 Discord 服务器中不存在，请先点击“立即同步频道”刷新列表。' });
                        return;
                    }
                    createOptions.parent = parentId;
                }

                if (
                    body.topic &&
                    [ChannelType.GuildText, ChannelType.GuildAnnouncement, ChannelType.GuildForum].includes(channelType)
                ) {
                    createOptions.topic = String(body.topic).slice(0, 1024);
                }

                const created = await guild.channels.create(createOptions);
                sendJson(res, 201, {
                    channel_id: created.id,
                    parent_id: created.parentId || null,
                    name: created.name,
                    channel_type: mapChannelType(created.type),
                    topic: 'topic' in created ? created.topic || null : null,
                    position: 'rawPosition' in created ? created.rawPosition : 0,
                });
                return;
            }

            if (req.url === '/actions/update-channel') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const channel = await guild.channels.fetch(String(body.channel_id));
                if (!channel) throw new Error('Channel not found');

                const editPayload = {};
                if (typeof body.name === 'string' && body.name.trim()) {
                    editPayload.name = body.name.trim().slice(0, 100);
                }
                if (channel.type !== ChannelType.GuildCategory && 'parent_id' in body) {
                    const nextParentId = body.parent_id ? String(body.parent_id) : null;
                    if (nextParentId !== (channel.parentId || null)) {
                        if (nextParentId) {
                            const parentChannel = await guild.channels.fetch(nextParentId).catch(() => null);
                            if (!parentChannel || parentChannel.type !== ChannelType.GuildCategory) {
                                sendJson(res, 422, { error: '所选分类在 Discord 服务器中不存在，请先点击“立即同步频道”刷新列表。' });
                                return;
                            }
                        }
                        editPayload.parent = nextParentId;
                    }
                }
                if (
                    'topic' in body &&
                    [ChannelType.GuildText, ChannelType.GuildAnnouncement, ChannelType.GuildForum].includes(channel.type)
                ) {
                    editPayload.topic = body.topic ? String(body.topic).slice(0, 1024) : null;
                }

                const updated = await channel.edit(editPayload, 'PCMS admin updated channel');
                sendJson(res, 200, {
                    channel_id: updated.id,
                    parent_id: updated.parentId || null,
                    name: updated.name,
                    channel_type: mapChannelType(updated.type),
                    topic: 'topic' in updated ? updated.topic || null : null,
                    position: 'rawPosition' in updated ? updated.rawPosition : 0,
                });
                return;
            }

            if (req.url === '/actions/delete-channel') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                try {
                    const channel = await guild.channels.fetch(String(body.channel_id));
                    if (channel) {
                        await channel.delete(String(body.reason || 'PCMS admin deleted channel'));
                    }
                    sendJson(res, 200, { deleted: true, channel_id: String(body.channel_id) });
                } catch (err) {
                    if (err?.code === 10003) {
                        sendJson(res, 200, { deleted: true, already_missing: true, channel_id: String(body.channel_id) });
                        return;
                    }
                    throw err;
                }
                return;
            }

            if (req.url === '/actions/kick-member') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                try {
                    const member = await guild.members.fetch(String(body.discord_user_id));
                    if (!member.kickable) {
                        sendJson(res, 422, { error: '无法踢出该成员（对方可能是服务器所有者，或身份组高于 Bot，或 Bot 缺少踢出成员权限）。' });
                        return;
                    }

                    await member.kick(String(body.reason || 'PCMS admin kicked member'));
                    sendJson(res, 200, { kicked: true, discord_user_id: String(body.discord_user_id) });
                } catch (err) {
                    if (err?.code === 10007) {
                        sendJson(res, 200, { kicked: true, already_left: true, discord_user_id: String(body.discord_user_id) });
                        return;
                    }
                    throw err;
                }
                return;
            }

            if (req.url === '/actions/remove-timeout') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const member = await guild.members.fetch(String(body.discord_user_id));
                if (!member.isCommunicationDisabled()) {
                    sendJson(res, 200, {
                        discord_user_id: member.id,
                        timeout_removed: false,
                        reason: 'Member is not currently timed out.',
                    });
                    return;
                }

                if (!member.moderatable) {
                    throw new Error('Bot 权限不足（缺少 Moderate Members 权限，或目标成员为服务器拥有者/身份组高于 Bot）');
                }

                await member.timeout(null, String(body.reason || 'PCMS review'));

                sendJson(res, 200, {
                    discord_user_id: member.id,
                    timeout_removed: true,
                });
                return;
            }

            if (req.url === '/actions/send-dm') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const member = await guild.members.fetch(String(body.discord_user_id));
                const sent = await member.send({ content: String(body.content || '') });
                sendJson(res, 200, { discord_message_id: sent.id, delivered_via: 'dm' });
                return;
            }

            if (req.url === '/actions/send-message') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const channel = await guild.channels.fetch(String(body.channel_id));
                if (!channel || !('send' in channel)) {
                    throw new Error('Channel or thread not found or not sendable.');
                }

                if (body.unpin_previous === true && 'messages' in channel) {
                    try {
                        const pinned = await channel.messages.fetchPinned();
                        for (const msg of pinned.values()) {
                            if (msg.author?.id === client.user?.id) {
                                await msg.unpin().catch(() => {});
                            }
                        }
                    } catch {
                        // Ignore unpin failure if missing permissions.
                    }
                }

                const chunks = splitDiscordMessage(String(body.content || ''), 2000);
                let builtEmbed = null;
                if (body.embed && typeof body.embed === 'object') {
                    const embedData = body.embed;
                    const hasEmbedContent = Boolean(
                        (typeof embedData.title === 'string' && embedData.title.trim()) ||
                        (typeof embedData.description === 'string' && embedData.description.trim()) ||
                        (Array.isArray(embedData.fields) && embedData.fields.length > 0),
                    );

                    if (hasEmbedContent) {
                        builtEmbed = new EmbedBuilder();
                        if (embedData.title) builtEmbed.setTitle(String(embedData.title));
                        if (embedData.description) builtEmbed.setDescription(String(embedData.description));
                        if (embedData.url) builtEmbed.setURL(String(embedData.url));
                        if (typeof embedData.color === 'number') builtEmbed.setColor(embedData.color);
                        if (Array.isArray(embedData.fields) && embedData.fields.length > 0) {
                            builtEmbed.addFields(
                                embedData.fields.map((f) => ({
                                    name: String(f.name || '-'),
                                    value: String(f.value || '-'),
                                    inline: Boolean(f.inline),
                                })),
                            );
                        }
                    }
                }

                const sentMessages = [];
                for (let idx = 0; idx < chunks.length; idx++) {
                    const messagePayload = { content: chunks[idx] };
                    if (idx === 0 && builtEmbed) {
                        messagePayload.embeds = [builtEmbed];
                    }
                    const sent = await channel.send(messagePayload);
                    sentMessages.push(sent);
                }

                const primaryMessage = sentMessages[0];
                if (body.pin === true && primaryMessage && 'pin' in primaryMessage) {
                    await primaryMessage.pin().catch(() => {});
                }

                sendJson(res, 200, {
                    discord_message_id: primaryMessage.id,
                    discord_message_ids: sentMessages.map((msg) => msg.id),
                    channel_id: channel.id,
                });
                return;
            }

            if (req.url === '/actions/create-ticket-thread') {
                const guild = await resolveTargetGuild(body.guild_id);
                if (!guild) throw new Error('Guild not found');

                const targetChannel = await guild.channels.fetch(String(body.channel_id));
                if (!targetChannel || !('threads' in targetChannel)) {
                    throw new Error('Target channel not found or does not support threads.');
                }

                const thread = await targetChannel.threads.create({
                    name: String(body.thread_name || `ticket-${body.ticket_number || 'support'}`).slice(0, 90),
                    type: ChannelType.PrivateThread,
                    reason: `PCMS Ticket ${body.ticket_number || ''}: ${body.subject || ''}`.slice(0, 100),
                });

                threadTracker.markTicketThread(thread.id);

                if (body.partner_discord_id) {
                    await thread.members.add(String(body.partner_discord_id)).catch(() => {});
                }
                if (body.staff_discord_id) {
                    await thread.members.add(String(body.staff_discord_id)).catch(() => {});
                }

                if (body.welcome_text) {
                    await thread.send(String(body.welcome_text));
                }

                if (body.previous_thread_id && String(body.previous_thread_id) !== thread.id) {
                    const oldThread = await guild.channels.fetch(String(body.previous_thread_id)).catch(() => null);
                    if (oldThread && 'send' in oldThread) {
                        await oldThread.send(`📌 本工单已分配至 <#${targetChannel.id}>，请前往新私有讨论串 <#${thread.id}> 继续沟通。`).catch(() => {});
                        if ('setArchived' in oldThread) {
                            await oldThread.setArchived(true).catch(() => {});
                        }
                    }
                }

                sendJson(res, 201, {
                    thread_id: thread.id,
                    channel_id: targetChannel.id,
                });
                return;
            }

            sendJson(res, 404, { message: 'Unknown action' });
        } catch (error) {
            console.error(`[discord-bot] Action ${req.url} failed:`, error.message);
            sendJson(res, 500, { message: error.message });
        }
        return;
    }

    sendJson(res, 404, { message: 'Not Found' });
});

controlServer.listen(controlPort, controlHost, () => {
    console.log(`[discord-bot] Control server listening on http://${controlHost}:${controlPort}`);
});

client.login(token).catch(async (error) => {
    console.error('[discord-bot] Login failed:', error.message);
    try {
        await api.sendEvent(
            {
                event_type: 'bot.invalid_token',
                guild_id: guildId,
                status: 'offline',
                payload: { message: error.message },
            },
            `bot-login-failed-${crypto.randomUUID()}`,
        );
    } catch {
        // Ignore if backend is offline.
    }
    process.exit(1);
});
